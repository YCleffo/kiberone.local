<?php

namespace backend\controllers\api\v1\staff;

use app\models\AdminGroup;
use yii\db\Query;

class SearchController extends BaseStaffApiController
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

    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
        ]);
    }

    /**
     * @param string $q
     * @param int|string $full
     * @return array
     */
    public function actionIndex($q = '', $full = 0)
    {
        $q = mb_substr(trim((string)$q), 0, 100);
        if (mb_strlen($q) < 2) {
            return $this->success(['results' => [], 'totalCount' => 0, 'hasMore' => false]);
        }

        $isFull = filter_var($full, FILTER_VALIDATE_BOOLEAN) || (string)$full === '1';
        $limit = $isFull ? self::FULL_LIMIT : self::QUICK_LIMIT;
        $needle = addcslashes($q, '%_\\');

        $actor = $this->getActor();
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
            ->select(['id', 'first_name', 'last_name', 'email', 'phone_number', 'last_visit'])
            ->from('users')
            ->where([
                'or',
                ['like', 'first_name', $needle],
                ['like', 'last_name', $needle],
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
        foreach ($rows as $row) {
            $subtitle = array_filter([$row['email'] ?? null, $row['phone_number'] ?? null]);
            $results[] = [
                'type' => 'student',
                'id' => (int)$row['id'],
                'title' => trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                'subtitle' => implode(' | ', $subtitle),
                'phone' => $row['phone_number'],
                'email' => $row['email'],
                'avatar' => null,
                'last_visit' => $row['last_visit'],
                'is_online' => false,
            ];
        }

        $parentsQuery = (new Query())
            ->select(['id', 'first_name', 'last_name', 'email', 'phone', 'avatar'])
            ->from('parents')
            ->where([
                'or',
                ['like', 'first_name', $needle],
                ['like', 'last_name', $needle],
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
        }
        $rows = $this->fetchLimited($parentsQuery, $limit, $hasMore);
        foreach ($rows as $row) {
            $subtitle = array_filter([$row['email'] ?? null, $row['phone'] ?? null]);
            $results[] = [
                'type' => 'parent',
                'id' => (int)$row['id'],
                'title' => trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                'subtitle' => implode(' | ', $subtitle),
                'phone' => $row['phone'],
                'email' => $row['email'],
                'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($row['avatar'], 150),
                'is_online' => false,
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
            ->select(['id', 'first_name', 'last_name', 'email', 'role', 'avatar', 'last_visit', 'online'])
            ->from('admins')
            ->where([
                'or',
                ['like', 'first_name', $needle],
                ['like', 'last_name', $needle],
                ['like', 'email', $needle],
            ]);
        $rows = $this->fetchLimited($adminsQuery, $limit, $hasMore);
        foreach ($rows as $row) {
            $role = mb_strtolower(trim((string)($row['role'] ?? '')), 'UTF-8');
            $results[] = [
                'type' => 'admin',
                'id' => (int)$row['id'],
                'title' => trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                'subtitle' => (string)($row['email'] ?? ''),
                'phone' => null,
                'email' => $row['email'],
                'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($row['avatar'], 150),
                'roleLabel' => self::ROLE_LABELS[$role] ?? 'Сотрудник',
                'last_visit' => $row['last_visit'],
                'is_online' => (int)$row['online'] === 1,
            ];
        }

        $tasksQuery = (new Query())
            ->select(['id', 'title', 'description'])
            ->from('tasks')
            ->where([
                'or',
                ['like', 'title', $needle],
                ['like', 'description', $needle],
            ])
            ->andWhere(['admin_id' => (int)$actor->id]);
        $rows = $this->fetchLimited($tasksQuery, $limit, $hasMore);
        foreach ($rows as $row) {
            $results[] = [
                'type' => 'task',
                'id' => (int)$row['id'],
                'title' => (string)$row['title'],
                'subtitle' => $this->previewText($row['description']),
            ];
        }

        $notesQuery = (new Query())
            ->select(['id', 'date', 'note'])
            ->from('trainer_notes')
            ->where(['like', 'note', $needle]);
        if (!$isAdmin) {
            $notesQuery->andWhere(['group_id' => $allowedGroupIds]);
        }
        $rows = $this->fetchLimited($notesQuery, $limit, $hasMore);
        foreach ($rows as $row) {
            $results[] = [
                'type' => 'note',
                'id' => (int)$row['id'],
                'title' => 'Заметка (' . $row['date'] . ')',
                'subtitle' => $this->previewText($row['note']),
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

        return $this->success([
            'results' => $results,
            'totalCount' => count($results),
            'hasMore' => $hasMore,
        ]);
    }

    private function fetchLimited(Query $query, int $limit, bool &$hasMore): array
    {
        $rows = $query->orderBy(['id' => SORT_ASC])->limit($limit + 1)->all();
        if (count($rows) > $limit) {
            $hasMore = true;
            array_pop($rows);
        }

        return $rows;
    }

    private function previewText(?string $value): string
    {
        $plain = trim(strip_tags((string)$value));

        return $plain === '' ? '' : mb_substr($plain, 0, 50) . '...';
    }
}
