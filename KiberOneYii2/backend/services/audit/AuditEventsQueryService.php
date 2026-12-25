<?php

namespace backend\services\audit;

use app\models\Admins;
use app\models\AuditEvent;
use app\models\Parents;
use app\models\Users;
use backend\components\Pagination;
use Yii;
use yii\db\Expression;

/**
 * Выборки, фильтры и сериализация журнала событий для staff API.
 * Контроллеры остаются тонкими: verbs + envelope-adapter.
 */
final class AuditEventsQueryService
{
    private const MAX_PAGE_SIZE = 100;
    private const DEFAULT_PAGE_SIZE = 20;

    /**
     * @param array<string,mixed> $query GET-параметры запроса
     * @return array<string,mixed>
     */
    public function listEvents(array $query): array
    {
        $page = max(1, (int)($query['page'] ?? 1));
        $pageSize = Pagination::clamp((int)($query['pageSize'] ?? self::DEFAULT_PAGE_SIZE), self::MAX_PAGE_SIZE);

        $modelQuery = $this->buildFilteredQuery($query);
        $total = (int)$modelQuery->count();
        $offset = ($page - 1) * $pageSize;

        $rows = $modelQuery
            ->offset($offset)
            ->limit($pageSize)
            ->all();

        $items = $this->serializeItems($rows);

        return [
            'success' => true,
            'items' => $items,
        ] + Pagination::meta($page, $pageSize, $total);
    }

    /**
     * @return array<string,mixed>
     */
    public function view(int $id): array
    {
        $row = AuditEvent::findOne($id);
        if (!$row) {
            return [
                'success' => false,
                'code' => 'not_found',
                'message' => 'Запись не найдена.',
                'status' => 404,
            ];
        }

        return [
            'success' => true,
            'item' => $this->serializeItems([$row])[0],
        ];
    }

    /**
     * @param array<string,mixed> $params
     * @return \yii\db\ActiveQuery
     */
    private function buildFilteredQuery(array $params): \yii\db\ActiveQuery
    {
        $query = AuditEvent::find();

        // Search filter
        $search = trim((string)($params['search'] ?? ''));
        if ($search !== '') {
            $query->andWhere([
                'or',
                ['like', 'summary', $search],
                ['like', 'action', $search],
                ['like', 'subject_type', $search],
                ['like', 'subject_id', $search],
                ['like', 'route', $search],
            ]);
        }

        // Category filter
        $category = trim((string)($params['category'] ?? 'all'));
        if ($category !== '' && $category !== 'all') {
            $categoryMap = [
                'attendance' => ['attendance.save', 'attendance.saveRestorative'],
                'note' => ['note.create', 'note.update', 'note.delete'],
                'task' => ['task.create', 'task.update', 'task.delete', 'tasks.create', 'tasks.update', 'tasks.delete'],
                'group' => ['group.create', 'group.update', 'group.delete', 'group.assign_students', 'groups.create', 'groups.update', 'groups.delete', 'admingroup.create', 'admingroup.delete'],
                'student' => ['student.create', 'student.update', 'student.delete', 'users.create', 'users.update', 'users.delete', 'invite.create'],
                'module' => ['module.create', 'module.update', 'module.delete', 'modules.create', 'modules.update', 'modules.delete'],
                'staff' => ['staff.update_groups', 'staff.update_role', 'admins.create', 'admins.update', 'admins.delete'],
                'auth' => ['auth.login.success', 'auth.logout', 'auth.logout_all', 'auth.password.change'],
                'settings' => ['settings.patch'],
            ];

            if (isset($categoryMap[$category])) {
                $conditions = ['or'];
                foreach ($categoryMap[$category] as $prefix) {
                    $conditions[] = ['like', 'action', $prefix];
                }
                $query->andWhere($conditions);
            } else {
                $query->andWhere(['like', 'action', $category]);
            }
        }

        // Result filter
        $result = trim((string)($params['result'] ?? ''));
        if ($result !== '') {
            $query->andWhere(['result' => $result]);
        }

        // Actor type filter
        $actorType = trim((string)($params['actor_type'] ?? ''));
        if ($actorType !== '') {
            $query->andWhere(['actor_type' => $actorType]);
        }

        // Date range filter
        $from = trim((string)($params['from'] ?? ''));
        $to = trim((string)($params['to'] ?? ''));
        if ($from !== '' || $to !== '') {
            $toTime = strtotime($to !== '' ? $to : 'now') ? date('Y-m-d H:i:s', strtotime($to !== '' ? $to : 'now')) : null;
            $fromTime = strtotime($from) ? date('Y-m-d H:i:s', strtotime($from)) : null;

            if ($fromTime) {
                $query->andWhere(['>=', 'occurred_at', $fromTime]);
            }
            if ($toTime) {
                $query->andWhere(['<=', 'occurred_at', $toTime]);
            }
        }

        // Sorting
        $sort = $this->resolveSortExpression($params);
        if ($sort['byActor']) {
            $query->orderBy([
                new Expression($this->actionSortExpression()),
                'id' => SORT_DESC,
            ]);
        } else {
            $query->orderBy([$sort['field'] => $sort['dir']]);
        }

        return $query;
    }

    /**
     * Разрешение сортировки журнала в allowed-поля и направление.
     *
     * @param array<string,mixed> $params
     * @return array{field:string,dir:int,byActor:bool}
     */
    public function resolveSortExpression(array $params): array
    {
        $sortBy = trim((string)($params['sort_by'] ?? 'occurred_at'));
        $dir = strtoupper(trim((string)($params['sort_dir'] ?? 'DESC'))) === 'ASC' ? SORT_ASC : SORT_DESC;

        $field = match ($sortBy) {
            'actor_type' => 'actor_type',
            'action' => 'action',
            'result' => 'result',
            default => 'occurred_at',
        };

        return ['field' => $field, 'dir' => $dir, 'byActor' => $sortBy === 'actor'];
    }

    /**
     * @param AuditEvent[] $rows
     * @return array<int,array<string,mixed>>
     */
    private function serializeItems(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $actorTypes = array_unique(array_column($rows, 'actor_type'));
        $staffIds = [];
        $userIds = [];
        $parentIds = [];
        foreach ($rows as $row) {
            $id = (int)$row->actor_id;
            if ($id <= 0) {
                continue;
            }
            if ($row->actor_type === 'staff') {
                $staffIds[] = $id;
            } elseif ($row->actor_type === 'parent') {
                $parentIds[] = $id;
            } else {
                $userIds[] = $id;
            }
        }

        $staffNames = $staffIds !== []
            ? Admins::find()
                ->select(['id', 'first_name', 'last_name', 'email'])
                ->where(['id' => array_unique($staffIds)])
                ->indexBy('id')
                ->all()
            : [];
        $userNames = $userIds !== []
            ? Users::find()
                ->select(['id', 'first_name', 'last_name', 'email'])
                ->where(['id' => array_unique($userIds)])
                ->indexBy('id')
                ->all()
            : [];
        $parentNames = $parentIds !== []
            ? Parents::find()
                ->select(['id', 'first_name', 'last_name', 'email'])
                ->where(['id' => array_unique($parentIds)])
                ->indexBy('id')
                ->all()
            : [];

        $items = [];
        foreach ($rows as $row) {
            $actorId = (int)$row->actor_id;
            $actorName = null;
            $actorEmail = null;

            if ($row->actor_type === 'staff' && isset($staffNames[$actorId])) {
                $staff = $staffNames[$actorId];
                $actorName = trim($staff->first_name . ' ' . $staff->last_name);
                $actorEmail = $staff->email;
            } elseif ($row->actor_type === 'parent' && isset($parentNames[$actorId])) {
                $parent = $parentNames[$actorId];
                $actorName = trim($parent->first_name . ' ' . $parent->last_name);
                $actorEmail = $parent->email;
            } elseif (isset($userNames[$actorId])) {
                $user = $userNames[$actorId];
                $actorName = trim($user->first_name . ' ' . $user->last_name);
                $actorEmail = $user->email;
            }

            $items[] = $this->serializeItem($row, $actorName, $actorEmail);
        }

        return $items;
    }

    /**
     * @return array<string,mixed>
     */
    private function serializeItem(AuditEvent $row, ?string $actorName = null, ?string $actorEmail = null): array
    {
        $actorType = (string)$row->actor_type;
        $action = (string)$row->action;

        return [
            'id' => (int)$row->id,
            'occurred_at' => $row->occurred_at,
            'actor_type' => $actorType,
            'actor_id' => (int)$row->actor_id,
            'actor_name' => $actorName,
            'actor_email' => $actorEmail,
            'actor_initials' => $actorName !== null ? $this->initials($actorName) : '??',
            'actor_label' => $this->actorLabel($actorType, $actorName),
            'subject_type' => $row->subject_type,
            'subject_id' => $row->subject_id !== null ? (string)$row->subject_id : null,
            'action' => $action,
            'action_label' => $this->actionLabels()[$action] ?? $action,
            'summary' => $row->summary,
            'result' => $row->result,
            'http_method' => $row->http_method,
            'route' => $row->route,
            'category' => $this->categorize($action),
            'changes' => $row->changes_json ? json_decode($row->changes_json, true) : null,
            'metadata' => $row->metadata_json ? json_decode($row->metadata_json, true) : null,
            'session_id' => $row->session_id,
            'request_id' => $row->request_id,
        ];
    }

    private function actorLabel(string $actorType, ?string $actorName): string
    {
        return match ($actorType) {
            'staff' => 'Сотрудник: ' . ($actorName ?? '—'),
            'student' => 'Ученик: ' . ($actorName ?? '—'),
            'parent' => 'Родитель: ' . ($actorName ?? '—'),
            default => 'Система',
        };
    }

    private function categorize(string $action): string
    {
        return match (true) {
            str_starts_with($action, 'attendance.') => 'attendance',
            str_starts_with($action, 'note.') => 'note',
            str_starts_with($action, 'task.') || str_starts_with($action, 'tasks.') => 'task',
            str_starts_with($action, 'group.') || str_starts_with($action, 'groups.') || str_starts_with($action, 'admingroup.') => 'group',
            str_starts_with($action, 'student.') || str_starts_with($action, 'users.') || str_starts_with($action, 'invite.') => 'student',
            str_starts_with($action, 'module.') || str_starts_with($action, 'modules.') => 'module',
            str_starts_with($action, 'staff.') || str_starts_with($action, 'admins.') => 'staff',
            str_starts_with($action, 'auth.') => 'auth',
            str_starts_with($action, 'settings.') => 'settings',
            default => 'other',
        };
    }

    /**
     * @return array<string,string>
     */
    private function actionLabels(): array
    {
        return [
            'attendance.save' => 'Сохранение посещаемости',
            'attendance.saveRestorative' => 'Сохранение отработки',
            'trainer_note.create' => 'Создание заметки',
            'trainer_note.update' => 'Изменение заметки',
            'trainer_note.delete' => 'Удаление заметки',
            'task.create' => 'Создание задачи',
            'task.update' => 'Изменение задачи',
            'task.delete' => 'Удаление задачи',
            'group.create' => 'Создание группы',
            'group.update' => 'Изменение группы',
            'group.delete' => 'Удаление группы',
            'group.assign_students' => 'Назначение учеников',
            'student.create' => 'Добавление ученика',
            'student.update' => 'Изменение ученика',
            'student.delete' => 'Удаление ученика',
            'module.create' => 'Создание модуля',
            'module.update' => 'Изменение модуля',
            'module.delete' => 'Удаление модуля',
            'auth.login.success' => 'Вход в систему',
            'auth.logout' => 'Выход из системы',
            'auth.logout_all' => 'Завершение всех сессий',
            'auth.password.change' => 'Смена пароля',
            'settings.patch' => 'Изменение настроек',
        ];
    }

    private function actionSortExpression(): string
    {
        $db = Yii::$app->db;
        $cases = [];
        foreach ($this->actionLabels() as $action => $label) {
            $cases[] = 'WHEN ' . $db->quoteValue($action) . ' THEN ' . $db->quoteValue($label);
        }

        return "CONCAT((CASE action " . implode(' ', $cases) . ' ELSE action END), \' \', action)';
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        if (count($parts) >= 2) {
            return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1), 'UTF-8');
        }
        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2), 'UTF-8');
        }
        return '??';
    }
}