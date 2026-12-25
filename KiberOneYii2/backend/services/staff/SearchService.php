<?php

namespace backend\services\staff;

use app\models\AccountSettings;
use app\models\AdminGroup;
use app\models\Admins;
use app\models\ApiSession;
use app\models\ChatParticipant;
use backend\services\avatar\AvatarService;
use backend\services\chat\ChatParticipantService;
use backend\services\chat\PresenceService;
use backend\services\settings\PrivacySettingsService;
use backend\services\settings\SettingsService;
use yii\db\Expression;
use yii\db\Query;

/**
 * Глобальный поиск staff API: запросы, фильтрация по группам куратора
 * и сериализация выдаются сервисом; контроллер только отдаёт envelope.
 */
final class SearchService
{
    private const ROLE_LABELS = [
        'superadmin' => 'Суперадмин',
        'суперадмин' => 'Суперадмин',
        'admin' => 'Администратор',
        'администратор' => 'Администратор',
        'tutor' => 'Тьютор',
        'тьютор' => 'Тьютор',
        'assistant' => 'Помощник',
        'помощник' => 'Помощник',
    ];

    private const QUICK_LIMIT = 5;
    private const FULL_LIMIT = 50;

    /**
     * @param Admins $actor
     * @param string $rawQuery
     * @param int|string|bool $full
     * @return array<string,mixed>
     */
    public function search(Admins $actor, string $rawQuery, $full = 0): array
    {
        $q = mb_substr(trim($rawQuery), 0, 100);
        if (mb_strlen($q) < 2) {
            return ['success' => true, 'results' => [], 'totalCount' => 0, 'hasMore' => false];
        }

        $isFull = filter_var($full, FILTER_VALIDATE_BOOLEAN) || (string)$full === '1';
        $limit = $isFull ? self::FULL_LIMIT : self::QUICK_LIMIT;
        $needle = $q;

        $isAdmin = $actor->isAdmin();
        $allowedGroupIds = [];
        if (!$isAdmin) {
            $allowedGroupIds = array_map('intval', AdminGroup::find()
                ->select('group_id')
                ->where(['admin_id' => $actor->id])
                ->column());
            if ($allowedGroupIds === []) {
                $allowedGroupIds = [0];
            }
        }

        $results = [];
        $hasMore = false;

        $usersQuery = (new Query())
            ->select(['id', 'first_name', 'last_name', 'email', 'phone_number', 'avatar', 'last_visit'])
            ->from('users')
            ->where([
                'or',
                ['like', 'first_name', $needle],
                ['like', 'last_name', $needle],
                ['like', new Expression("CONCAT_WS(' ', first_name, last_name)"), $needle],
                ['like', new Expression("CONCAT_WS(' ', last_name, first_name)"), $needle],
                ['like', 'email', $needle],
                ['like', 'phone_number', $needle],
            ]);
        if (!$isAdmin) {
            $usersQuery->andWhere(['in', 'id', (new Query())
                ->select('student_id')
                ->from('student_group_memberships')
                ->where([
                    'group_id' => $allowedGroupIds,
                    'status' => 'active',
                    'left_at' => null,
                ])]);
        }
        $rows = $this->fetchLimited($usersQuery, $limit, $hasMore);
        $studentPrivacy = $this->searchPrivacy(ChatParticipant::TYPE_STUDENT, $rows);
        foreach ($rows as $row) {
            $subtitle = array_filter([$row['email'] ?? null, $row['phone_number'] ?? null]);
            $results[] = [
                'type' => 'student',
                'id' => (int)$row['id'],
                'chat_user_id' => $studentPrivacy[$row['id']]['allow_messages'] ? (int)$row['id'] : null,
                'title' => trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                'subtitle' => implode(' | ', $subtitle),
                'avatar' => AvatarService::getThumbnailPath($row['avatar'], 150),
                'is_online' => $studentPrivacy[$row['id']]['show_online_status'] && PresenceService::isOnline($row['last_visit']),
            ];
        }

        $parentsQuery = (new Query())
            ->select(['id', 'first_name', 'last_name', 'email', 'phone', 'avatar'])
            ->from('parents')
            ->where([
                'or',
                ['like', 'first_name', $needle],
                ['like', 'last_name', $needle],
                ['like', new Expression("CONCAT_WS(' ', first_name, last_name)"), $needle],
                ['like', new Expression("CONCAT_WS(' ', last_name, first_name)"), $needle],
                ['like', 'email', $needle],
                ['like', 'phone', $needle],
            ]);
        if (!$isAdmin) {
            $allowedStudentIds = (new Query())
                ->select('student_id')
                ->from('student_group_memberships')
                ->where([
                    'group_id' => $allowedGroupIds,
                    'status' => 'active',
                    'left_at' => null,
                ]);
            $parentsQuery->andWhere(['in', 'id', (new Query())
                ->select('parent_id')
                ->from('parent_student')
                ->where(['in', 'student_id', $allowedStudentIds])]);
            $parentsQuery->addSelect(['student_id' => (new Query())
                ->select('student_id')
                ->from('parent_student')
                ->where('parent_student.parent_id = parents.id')
                ->andWhere(['in', 'student_id', $allowedStudentIds])
                ->orderBy(['student_id' => SORT_ASC])
                ->limit(1)]);
        }
        $rows = $this->fetchLimited($parentsQuery, $limit, $hasMore);
        $parentIds = array_map('intval', array_column($rows, 'id'));
        $parentPrivacy = (new PrivacySettingsService())->loadMany('parent', $parentIds);
        $onlineParents = ApiSession::find()->select('actor_id')->distinct()
            ->where(['actor_type' => 'parent', 'actor_id' => $parentIds, 'revoked_at' => null])
            ->andWhere(['>=', 'last_used_at', date('Y-m-d H:i:s', time() - PresenceService::ONLINE_TTL_SECONDS)])
            ->andWhere(['>', 'expires_at', date('Y-m-d H:i:s')])->column();
        $onlineParentIds = array_fill_keys($onlineParents, true);
        foreach ($rows as $row) {
            $subtitle = array_filter([$row['email'] ?? null, $row['phone'] ?? null]);
            $results[] = [
                'type' => 'parent',
                'id' => (int)$row['id'],
                'student_id' => isset($row['student_id']) ? (int)$row['student_id'] : null,
                'title' => trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                'subtitle' => implode(' | ', $subtitle),
                'avatar' => AvatarService::getThumbnailPath($row['avatar'], 150),
                'is_online' => $parentPrivacy[$row['id']]['show_online_status'] && isset($onlineParentIds[$row['id']]),
            ];
        }

        $homeworksQuery = (new Query())
            ->select(['id', 'title', 'description'])
            ->from('homeworks')
            ->where([
                'or',
                ['like', 'title', $needle],
                ['like', 'description', $needle],
            ]);
        if (!$isAdmin) {
            $allowedLessonIds = (new Query())
                ->select('lessons.id')
                ->from('lessons')
                ->innerJoin('group_modules', 'group_modules.id = lessons.group_module_id')
                ->where(['group_modules.group_id' => $allowedGroupIds]);
            $homeworksQuery->andWhere(['in', 'lesson_id', $allowedLessonIds]);
        }
        $rows = $this->fetchLimited($homeworksQuery, $limit, $hasMore);
        foreach ($rows as $row) {
            $results[] = [
                'type' => 'homework',
                'id' => (int)$row['id'],
                'title' => (string)$row['title'],
                'subtitle' => $this->previewText($row['description']),
            ];
        }

        $adminsQuery = (new Query())
            ->select(['id', 'first_name', 'last_name', 'email', 'role', 'avatar', 'online', 'last_visit'])
            ->from('admins')
            ->where([
                'or',
                ['like', 'first_name', $needle],
                ['like', 'last_name', $needle],
                ['like', new Expression("CONCAT_WS(' ', first_name, last_name)"), $needle],
                ['like', new Expression("CONCAT_WS(' ', last_name, first_name)"), $needle],
                ['like', 'email', $needle],
            ]);
        $rows = $this->fetchLimited($adminsQuery, $limit, $hasMore);
        $staffPrivacy = $this->searchPrivacy(ChatParticipant::TYPE_STAFF, $rows);
        $participants = new ChatParticipantService();
        foreach ($rows as $row) {
            $role = mb_strtolower(trim((string)($row['role'] ?? '')), 'UTF-8');
            $privacy = $staffPrivacy[$row['id']];
            $results[] = [
                'type' => 'admin',
                'id' => (int)$row['id'],
                'chat_user_id' => (int)$row['id'] === (int)$actor->id || !$privacy['allow_messages'] ? null
                    : $participants->legacyChatUserIdForPrincipal(ChatParticipant::TYPE_STAFF, (int)$row['id']),
                'title' => trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                'subtitle' => (string)($row['email'] ?? ''),
                'avatar' => AvatarService::getThumbnailPath($row['avatar'], 150),
                'roleLabel' => self::ROLE_LABELS[$role] ?? 'Сотрудник',
                'is_online' => $privacy['show_online_status'] && PresenceService::isOnline($row['last_visit'], (bool)$row['online']),
            ];
        }

        $taskTitle = new Expression("CASE title WHEN 'task' THEN 'Задача' WHEN 'note' THEN 'Заметка' ELSE title END");
        $tasksQuery = (new Query())
            ->select(['id', 'title' => $taskTitle, 'description', 'date'])
            ->from('tasks')
            ->where([
                'or',
                ['like', $taskTitle, $needle],
                ['like', 'description', $needle],
            ])
            ->andWhere(['admin_id' => (int)$actor->id])
            ->andWhere(['<>', 'direction', 'happy']);
        $rows = $this->fetchLimited($tasksQuery, $limit, $hasMore);
        foreach ($rows as $row) {
            $results[] = [
                'type' => 'task',
                'id' => (int)$row['id'],
                'title' => (string)$row['title'],
                'subtitle' => implode(' · ', array_filter([
                    $row['date'] ? date('d.m.Y', strtotime($row['date'])) : null,
                    $this->previewText($row['description']),
                ])),
            ];
        }

        $groupsQuery = (new Query())
            ->select(['id', 'name', 'day', 'time'])
            ->from('groups')
            ->where(['like', 'name', $needle]);
        if (!$isAdmin) {
            $groupsQuery->andWhere(['id' => $allowedGroupIds]);
        }
        $rows = $this->fetchLimited($groupsQuery, $limit, $hasMore);
        foreach ($rows as $row) {
            $results[] = [
                'type' => 'group',
                'id' => (int)$row['id'],
                'title' => 'Группа ' . $row['name'],
                'subtitle' => trim(($row['day'] ?? '') . ' ' . ($row['time'] ?? '')),
            ];
        }

        $modulesQuery = (new Query())
            ->select(['id', 'name', 'description'])
            ->from('modules')
            ->where([
                'or',
                ['like', 'name', $needle],
                ['like', 'description', $needle],
            ]);
        $rows = $this->fetchLimited($modulesQuery, $limit, $hasMore);
        foreach ($rows as $row) {
            $results[] = [
                'type' => 'module',
                'id' => (int)$row['id'],
                'title' => (string)$row['name'],
                'subtitle' => $this->previewText($row['description']),
            ];
        }

        return [
            'success' => true,
            'results' => $results,
            'totalCount' => count($results),
            'hasMore' => $hasMore,
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function fetchLimited(Query $query, int $limit, bool &$hasMore): array
    {
        $rows = $query->orderBy(['id' => SORT_ASC])->limit($limit + 1)->all();
        if (count($rows) > $limit) {
            $hasMore = true;
            array_pop($rows);
        }

        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,bool>>
     */
    private function searchPrivacy(string $actorType, array $rows): array
    {
        $ids = array_column($rows, 'id');
        if ($ids === []) {
            return [];
        }

        $settings = AccountSettings::find()
            ->where(['actor_type' => $actorType, 'actor_id' => $ids, 'scope' => SettingsService::SCOPE_PRIVACY])
            ->indexBy('actor_id')
            ->all();
        $privacy = new PrivacySettingsService();
        $result = [];
        foreach ($ids as $id) {
            $result[$id] = $privacy->normalize(isset($settings[$id]) ? $settings[$id]->getPayload() : []);
        }

        return $result;
    }

    private function previewText(?string $value): string
    {
        $plain = trim(strip_tags((string)$value));

        return mb_strlen($plain) > 50 ? mb_substr($plain, 0, 50) . '…' : $plain;
    }
}