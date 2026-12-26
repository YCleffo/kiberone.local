<?php

namespace backend\services\staff;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\ApiSession;
use app\models\ChatParticipant;
use backend\services\avatar\AvatarService;
use backend\services\chat\ChatParticipantService;
use backend\services\chat\PresenceService;
use backend\services\settings\PrivacySettingsService;
use yii\db\Expression;
use yii\db\Query;
use yii\web\BadRequestHttpException;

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

    private const TYPES = ['student', 'parent', 'homework', 'admin', 'task', 'group', 'module'];
    private const QUICK_LIMIT = 5;
    private const FULL_LIMIT = 50;

    /**
     * @param Admins $actor
     * @param string $rawQuery
     * @param int|string|bool $full
     * @return array<string,mixed>
     */
    public function search(Admins $actor, string $rawQuery, $full = 0, string $type = '', $page = 1): array
    {
        if ($type !== '' && !in_array($type, self::TYPES, true)) {
            throw new BadRequestHttpException('Неизвестная категория поиска.');
        }
        $page = filter_var($page, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
        if ($page === false) {
            throw new BadRequestHttpException('Неверный номер страницы.');
        }
        $q = mb_substr(trim(preg_replace('/\s+/u', ' ', $rawQuery) ?? ''), 0, 100);
        if (mb_strlen($q) < 2) {
            return ['success' => true, 'results' => [], 'totalCount' => 0, 'hasMore' => false, 'moreTypes' => []];
        }

        $isFull = filter_var($full, FILTER_VALIDATE_BOOLEAN) || (string)$full === '1';
        $limit = $isFull ? self::FULL_LIMIT : self::QUICK_LIMIT;
        $offset = ($page - 1) * $limit;

        $isAdmin = $actor->isAdmin();
        $allowedGroupIds = [];
        if (!$isAdmin && in_array($type, ['', 'student', 'parent', 'homework', 'group'], true)) {
            $allowedGroupIds = array_map('intval', AdminGroup::find()
                ->select('group_id')
                ->where(['admin_id' => $actor->id])
                ->column());
            if ($allowedGroupIds === []) {
                $allowedGroupIds = [0];
            }
        }

        $results = [];
        $moreTypes = [];
        $privacyService = new PrivacySettingsService();
        $nameFields = ["CONCAT_WS(' ', first_name, last_name)", "CONCAT_WS(' ', last_name, first_name)", 'last_name', 'first_name'];

        if ($type === '' || $type === 'student') {
            $usersQuery = (new Query())
                ->select(['id', 'first_name', 'last_name', 'email', 'phone_number', 'avatar', 'last_visit'])
                ->from('users')
                ->where([
                    'or',
                    ['like', 'first_name', $q],
                    ['like', 'last_name', $q],
                    ['like', new Expression("CONCAT_WS(' ', first_name, last_name)"), $q],
                    ['like', new Expression("CONCAT_WS(' ', last_name, first_name)"), $q],
                    ['like', 'email', $q],
                    ['like', 'phone_number', $q],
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
            $rows = $this->fetchLimited(
                $usersQuery, $limit, $offset, $q, $nameFields, 'student', $moreTypes
            );
            $studentPrivacy = $privacyService->loadMany(ChatParticipant::TYPE_STUDENT, array_column($rows, 'id'));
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
        }

        if ($type === '' || $type === 'parent') {
            $parentsQuery = (new Query())
                ->select(['id', 'first_name', 'last_name', 'email', 'phone', 'avatar'])
                ->from('parents')
                ->where([
                    'or',
                    ['like', 'first_name', $q],
                    ['like', 'last_name', $q],
                    ['like', new Expression("CONCAT_WS(' ', first_name, last_name)"), $q],
                    ['like', new Expression("CONCAT_WS(' ', last_name, first_name)"), $q],
                    ['like', 'email', $q],
                    ['like', 'phone', $q],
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
            $rows = $this->fetchLimited(
                $parentsQuery, $limit, $offset, $q, $nameFields, 'parent', $moreTypes
            );
            $parentIds = array_map('intval', array_column($rows, 'id'));
            $parentPrivacy = $privacyService->loadMany('parent', $parentIds);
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
        }

        if ($type === '' || $type === 'homework') {
            $homeworksQuery = (new Query())
                ->select(['id', 'title', 'description'])
                ->from('homeworks')
                ->where([
                    'or',
                    ['like', 'title', $q],
                    ['like', 'description', $q],
                ]);
            if (!$isAdmin) {
                $allowedLessonIds = (new Query())
                    ->select('lessons.id')
                    ->from('lessons')
                    ->innerJoin('group_modules', 'group_modules.id = lessons.group_module_id')
                    ->where(['group_modules.group_id' => $allowedGroupIds]);
                $homeworksQuery->andWhere(['in', 'lesson_id', $allowedLessonIds]);
            }
            $rows = $this->fetchLimited(
                $homeworksQuery, $limit, $offset, $q, ['title'], 'homework', $moreTypes
            );
            foreach ($rows as $row) {
                $results[] = [
                    'type' => 'homework',
                    'id' => (int)$row['id'],
                    'title' => (string)$row['title'],
                    'subtitle' => $this->previewText($row['description']),
                ];
            }
        }

        if ($type === '' || $type === 'admin') {
            $adminsQuery = (new Query())
                ->select(['id', 'first_name', 'last_name', 'email', 'role', 'avatar', 'online', 'last_visit'])
                ->from('admins')
                ->where([
                    'or',
                    ['like', 'first_name', $q],
                    ['like', 'last_name', $q],
                    ['like', new Expression("CONCAT_WS(' ', first_name, last_name)"), $q],
                    ['like', new Expression("CONCAT_WS(' ', last_name, first_name)"), $q],
                    ['like', 'email', $q],
                ]);
            $rows = $this->fetchLimited(
                $adminsQuery, $limit, $offset, $q, $nameFields, 'admin', $moreTypes
            );
            $staffPrivacy = $privacyService->loadMany(ChatParticipant::TYPE_STAFF, array_column($rows, 'id'));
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
        }

        if ($type === '' || $type === 'task') {
            $taskTitle = new Expression("CASE title WHEN 'task' THEN 'Задача' WHEN 'note' THEN 'Заметка' ELSE title END");
            $tasksQuery = (new Query())
                ->select(['id', 'title' => $taskTitle, 'description', 'date'])
                ->from('tasks')
                ->where([
                    'or',
                    ['like', $taskTitle, $q],
                    ['like', 'description', $q],
                ])
                ->andWhere(['admin_id' => (int)$actor->id])
                ->andWhere(['<>', 'direction', 'happy']);
            $rows = $this->fetchLimited(
                $tasksQuery, $limit, $offset, $q, [$taskTitle->expression], 'task', $moreTypes
            );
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
        }

        if ($type === '' || $type === 'group') {
            $groupsQuery = (new Query())
                ->select(['id', 'name', 'day', 'time'])
                ->from('groups')
                ->where(['like', 'name', $q]);
            if (!$isAdmin) {
                $groupsQuery->andWhere(['id' => $allowedGroupIds]);
            }
            $rows = $this->fetchLimited(
                $groupsQuery, $limit, $offset, $q, ['name'], 'group', $moreTypes
            );
            foreach ($rows as $row) {
                $results[] = [
                    'type' => 'group',
                    'id' => (int)$row['id'],
                    'title' => 'Группа ' . $row['name'],
                    'subtitle' => trim(($row['day'] ?? '') . ' ' . ($row['time'] ?? '')),
                ];
            }
        }

        if ($type === '' || $type === 'module') {
            $modulesQuery = (new Query())
                ->select(['id', 'name', 'description'])
                ->from('modules')
                ->where([
                    'or',
                    ['like', 'name', $q],
                    ['like', 'description', $q],
                ]);
            $rows = $this->fetchLimited(
                $modulesQuery, $limit, $offset, $q, ['name'], 'module', $moreTypes
            );
            foreach ($rows as $row) {
                $results[] = [
                    'type' => 'module',
                    'id' => (int)$row['id'],
                    'title' => (string)$row['name'],
                    'subtitle' => $this->previewText($row['description']),
                ];
            }
        }

        return [
            'success' => true,
            'results' => $results,
            'totalCount' => count($results),
            'hasMore' => $moreTypes !== [],
            'moreTypes' => $moreTypes,
        ];
    }

    /** @param string[] $fields Fixed SQL expressions for the visible name or title. */
    private function fetchLimited(
        Query $query, int $limit, int $offset, string $q, array $fields, string $type, array &$moreTypes
    ): array
    {
        $exact = $prefix = $contains = [];
        foreach ($fields as $field) {
            $exact[] = "$field = :exact";
            $prefix[] = "$field LIKE :prefix";
            $contains[] = "$field LIKE :contains";
        }
        $escaped = strtr($q, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
        $rank = new Expression('CASE WHEN ' . implode(' OR ', $exact) . ' THEN 0'
            . ' WHEN ' . implode(' OR ', $prefix) . ' THEN 1'
            . ' WHEN ' . implode(' OR ', $contains) . ' THEN 2 ELSE 3 END', [
            ':exact' => $q, ':prefix' => $escaped . '%', ':contains' => '%' . $escaped . '%',
        ]);
        $rows = $query->orderBy($rank)->addOrderBy(['id' => SORT_ASC])->offset($offset)->limit($limit + 1)->all();
        if (count($rows) > $limit) {
            array_pop($rows);
            $moreTypes[] = $type;
        }
        return $rows;
    }

    private function previewText(?string $value): string
    {
        $plain = trim(strip_tags((string)$value));

        return mb_strlen($plain) > 50 ? mb_substr($plain, 0, 50) . '…' : $plain;
    }
}