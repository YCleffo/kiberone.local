<?php

namespace backend\controllers\api\v1\staff;

use backend\components\auth\Role;

use app\models\Admins;
use app\models\AuditEvent;
use app\models\Parents;
use app\models\Users;
use Yii;
use yii\db\Expression;
use yii\db\Query;

class AuditEventsController extends BaseStaffApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'view' => ['GET', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $forbidden = $this->requireAdmin('Доступ запрещён. Требуются права администратора.');
        if ($forbidden !== null) {
            return $forbidden;
        }

        $request = Yii::$app->request;
        $page = max(1, (int)$request->get('page', 1));
        $pageSize = min(100, max(1, (int)$request->get('pageSize', 20)));

        $query = AuditEvent::find();

        // Search filter
        $search = trim((string)$request->get('search', ''));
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
        $category = trim((string)$request->get('category', 'all'));
        if ($category !== '' && $category !== 'all') {
            $categoryMap = [
                'attendance' => ['attendance.save', 'attendance.saveRestorative'],
                'note' => ['note.create', 'note.update', 'note.delete', 'trainernotes.create', 'trainernotes.update', 'trainernotes.delete'],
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
        $result = trim((string)$request->get('result', ''));
        if ($result !== '') {
            $query->andWhere(['result' => $result]);
        }

        // Actor type filter
        $actorType = trim((string)$request->get('actor_type', ''));
        if ($actorType !== '') {
            $query->andWhere(['actor_type' => $actorType]);
        }

        // Date range filter
        $from = trim((string)$request->get('from', ''));
        $to = trim((string)$request->get('to', ''));
        if ($from !== '' || $to !== '') {
            $toTime = strtotime($to !== '' ? $to : 'now') ?: time();
            $fromTime = strtotime($from !== '' ? $from : '-90 days', $toTime) ?: ($toTime - 90 * 86400);
            $query->andWhere(['between', 'occurred_at', date('Y-m-d 00:00:00', $fromTime), date('Y-m-d 23:59:59', $toTime)]);
        }

        $total = (int)(clone $query)->count();

        $sortBy = trim((string)$request->get('sort_by', ''));
        $sortDirection = strtolower(trim((string)$request->get('sort_dir', ''))) === 'desc'
            ? SORT_DESC
            : SORT_ASC;
        $sortExpression = $this->resolveSortExpression($sortBy);

        if ($sortExpression !== null) {
            $query->orderBy([
                new Expression($sortExpression . ($sortDirection === SORT_DESC ? ' DESC' : ' ASC')),
                'id' => $sortDirection,
            ]);
        } else {
            $query->orderBy(['occurred_at' => SORT_DESC, 'id' => SORT_DESC]);
        }

        $rows = $query
            ->limit($pageSize)
            ->offset(($page - 1) * $pageSize)
            ->all();

        // Batch pre-fetch actor details to avoid N+1
        $staffIds = [];
        $studentIds = [];
        $parentIds = [];

        foreach ($rows as $row) {
            if ($row->actor_type === 'staff' && $row->actor_id) {
                $staffIds[] = (int)$row->actor_id;
            } elseif ($row->actor_type === 'student' && $row->actor_id) {
                $studentIds[] = (int)$row->actor_id;
            } elseif ($row->actor_type === 'parent' && $row->actor_id) {
                $parentIds[] = (int)$row->actor_id;
            }
        }

        $staffMap = [];
        if ($staffIds !== []) {
            $admins = Admins::find()->where(['id' => array_unique($staffIds)])->all();
            foreach ($admins as $adm) {
                $staffMap[$adm->id] = [
                    'id' => (int)$adm->id,
                    'name' => $adm->fullName ?: $adm->email,
                    'role' => Role::forStaff($adm) ?: 'staff',
                    'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($adm->avatar, 150),
                ];
            }
        }

        $studentMap = [];
        if ($studentIds !== []) {
            $users = Users::find()->where(['id' => array_unique($studentIds)])->all();
            foreach ($users as $u) {
                $studentMap[$u->id] = [
                    'id' => (int)$u->id,
                    'name' => $u->fullName ?: $u->email,
                    'role' => 'student',
                    'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($u->avatar, 150),
                ];
            }
        }

        $parentMap = [];
        if ($parentIds !== []) {
            $parents = Parents::find()->where(['id' => array_unique($parentIds)])->all();
            foreach ($parents as $p) {
                $parentMap[$p->id] = [
                    'id' => (int)$p->id,
                    'name' => $p->fullName ?: $p->email,
                    'role' => 'parent',
                    'avatar' => null,
                ];
            }
        }

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->serializeItem($row, $staffMap, $studentMap, $parentMap);
        }

        return [
            'success' => true,
            'items' => $items,
            'data' => [
                'items' => $items,
                'total' => $total,
                'page' => $page,
                'pageSize' => $pageSize,
            ],
            'total' => $total,
            'page' => $page,
            'pageSize' => $pageSize,
        ];
    }

    /**
     * @param int|string $id
     * @return array
     */
    public function actionView($id): array
    {
        $forbidden = $this->requireAdmin('Доступ запрещён. Требуются права администратора.');
        if ($forbidden !== null) {
            return $forbidden;
        }

        $row = AuditEvent::findOne((int)$id);
        if (!$row) {
            return $this->fail('not_found', 'Запись не найдена.', 404);
        }

        $staffMap = [];
        $studentMap = [];
        $parentMap = [];

        if ($row->actor_type === 'staff' && $row->actor_id) {
            $adm = Admins::findOne($row->actor_id);
            if ($adm) {
                $staffMap[$adm->id] = [
                    'id' => (int)$adm->id,
                    'name' => $adm->fullName ?: $adm->email,
                    'role' => Role::forStaff($adm) ?: 'staff',
                ];
            }
        }

        if ($row->actor_type === 'student' && $row->actor_id && ($student = Users::findOne($row->actor_id))) {
            $studentMap[$student->id] = ['name' => $student->fullName ?: $student->email, 'role' => 'student'];
        } elseif ($row->actor_type === 'parent' && $row->actor_id && ($parent = Parents::findOne($row->actor_id))) {
            $parentMap[$parent->id] = ['name' => $parent->fullName ?: $parent->email, 'role' => 'parent'];
        }

        return [
            'success' => true,
            'item' => $this->serializeItem($row, $staffMap, $studentMap, $parentMap),
        ];
    }

    private function serializeItem(AuditEvent $row, array $staffMap, array $studentMap, array $parentMap): array
    {
        $actorInfo = [
            'type' => $row->actor_type ?: 'system',
            'id' => $row->actor_id ? (int)$row->actor_id : null,
            'name' => 'Система',
            'initials' => 'СИС',
            'role' => 'system',
            'avatar' => null,
        ];

        if ($row->actor_type === 'staff' && $row->actor_id && isset($staffMap[$row->actor_id])) {
            $s = $staffMap[$row->actor_id];
            $actorInfo['name'] = $s['name'];
            $actorInfo['role'] = $s['role'];
            $actorInfo['avatar'] = $s['avatar'] ?? null;
            $actorInfo['initials'] = $this->initials($s['name']);
        } elseif ($row->actor_type === 'student' && $row->actor_id && isset($studentMap[$row->actor_id])) {
            $st = $studentMap[$row->actor_id];
            $actorInfo['name'] = $st['name'];
            $actorInfo['role'] = $st['role'];
            $actorInfo['avatar'] = $st['avatar'] ?? null;
            $actorInfo['initials'] = $this->initials($st['name']);
        } elseif ($row->actor_type === 'parent' && $row->actor_id && isset($parentMap[$row->actor_id])) {
            $p = $parentMap[$row->actor_id];
            $actorInfo['name'] = $p['name'];
            $actorInfo['role'] = $p['role'];
            $actorInfo['initials'] = $this->initials($p['name']);
        } elseif ($row->actor_id) {
            $actorInfo['name'] = $row->actor_type . ' #' . $row->actor_id;
            $actorInfo['role'] = $row->actor_type;
            $actorInfo['initials'] = mb_substr($row->actor_type, 0, 2, 'UTF-8');
        }

        $category = $this->categorizeAction($row->action);
        $changes = !empty($row->changes_json) ? json_decode($row->changes_json, true) : null;
        $metadata = !empty($row->metadata_json) ? json_decode($row->metadata_json, true) : null;

        return [
            'id' => (int)$row->id,
            'request_id' => $row->request_id,
            'occurred_at' => $row->occurred_at,
            'formatted_time' => date('d.m.Y H:i:s', strtotime($row->occurred_at)),
            'channel' => $row->channel,
            'actor' => $actorInfo,
            'subject_type' => $row->subject_type,
            'subject_id' => $row->subject_id,
            'action' => $row->action,
            'category' => $category,
            'action_label' => $this->actionLabel($row->action),
            'summary' => $row->summary ?: $row->action,
            'result' => $row->result,
            'http_method' => $row->http_method,
            'route' => $row->route,
            'changes' => $changes,
            'metadata' => $metadata,
        ];
    }

    private function categorizeAction(string $action): string
    {
        if (str_starts_with($action, 'attendance.')) return 'attendance';
        if (str_starts_with($action, 'note.') || str_starts_with($action, 'trainernotes.')) return 'note';
        if (str_starts_with($action, 'task.') || str_starts_with($action, 'tasks.')) return 'task';
        if (str_starts_with($action, 'group.') || str_starts_with($action, 'groups.') || str_starts_with($action, 'admingroup.')) return 'group';
        if (str_starts_with($action, 'student.') || str_starts_with($action, 'users.') || str_starts_with($action, 'invite.')) return 'student';
        if (str_starts_with($action, 'module.') || str_starts_with($action, 'modules.')) return 'module';
        if (str_starts_with($action, 'staff.') || str_starts_with($action, 'admins.')) return 'staff';
        if (str_starts_with($action, 'auth.')) return 'auth';
        if (str_starts_with($action, 'settings.')) return 'settings';

        return 'other';
    }

    private function actionLabel(string $action): string
    {
        $labels = $this->actionLabels();

        return $labels[$action] ?? $action;
    }

    /**
     * @return array<string, string>
     */
    private function actionLabels(): array
    {
        return [
            'attendance.save' => 'Посещаемость',
            'attendance.saveRestorative' => 'Отработка',
            'note.create' => 'Создание заметки',
            'note.update' => 'Изменение заметки',
            'note.delete' => 'Удаление заметки',
            'trainernotes.create' => 'Создание заметки тьютора',
            'trainernotes.update' => 'Изменение заметки тьютора',
            'trainernotes.delete' => 'Удаление заметки тьютора',
            'task.create' => 'Создание задачи',
            'task.update' => 'Изменение задачи',
            'task.delete' => 'Удаление задачи',
            'group.create' => 'Создание группы',
            'group.update' => 'Изменение группы',
            'group.delete' => 'Удаление группы',
            'group.assign_students' => 'Назначение в группу',
            'student.create' => 'Добавление ученика',
            'student.update' => 'Редактирование ученика',
            'student.delete' => 'Удаление ученика',
            'invite.create' => 'Генерация инвайта',
            'module.create' => 'Создание модуля',
            'module.update' => 'Изменение модуля',
            'module.delete' => 'Удаление модуля',
            'staff.update_groups' => 'Назначение групп',
            'staff.update_role' => 'Смена роли',
            'staff.delete' => 'Удаление сотрудника',
            'auth.login.success' => 'Вход в систему',
            'auth.logout' => 'Выход из системы',
            'auth.logout_all' => 'Завершение сессий',
            'auth.password.change' => 'Смена пароля',
            'settings.patch' => 'Настройки',
        ];
    }

    private function resolveSortExpression(string $sortBy): ?string
    {
        switch ($sortBy) {
            case 'time':
                return 'occurred_at';
            case 'actor':
                return $this->actorSortExpression();
            case 'action':
                return $this->actionSortExpression();
            case 'summary':
                return "COALESCE(NULLIF(summary, ''), action)";
            case 'subject':
                return "CASE WHEN subject_type IS NULL OR subject_type = '' THEN '' ELSE CONCAT(subject_type, ' ', COALESCE(subject_id, '')) END";
            case 'result':
                return "CASE result WHEN 'success' THEN 'Успешно' WHEN 'denied' THEN 'Запрещено' ELSE 'Ошибка' END";
            default:
                return null;
        }
    }

    private function actorSortExpression(): string
    {
        $db = Yii::$app->db;
        $eventTable = $db->quoteTableName(AuditEvent::tableName());
        $adminsTable = $db->quoteTableName(Admins::tableName());
        $usersTable = $db->quoteTableName(Users::tableName());
        $parentsTable = $db->quoteTableName(Parents::tableName());
        $system = $db->quoteValue('Система');

        return "(CASE
            WHEN actor_type = 'staff' AND actor_id IS NOT NULL THEN (
                SELECT COALESCE(NULLIF(TRIM(CONCAT_WS(' ', a.first_name, a.last_name)), ''), a.email)
                FROM {$adminsTable} a WHERE a.id = {$eventTable}.actor_id LIMIT 1
            )
            WHEN actor_type = 'student' AND actor_id IS NOT NULL THEN (
                SELECT COALESCE(NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), ''), u.email)
                FROM {$usersTable} u WHERE u.id = {$eventTable}.actor_id LIMIT 1
            )
            WHEN actor_type = 'parent' AND actor_id IS NOT NULL THEN (
                SELECT COALESCE(NULLIF(TRIM(CONCAT_WS(' ', p.first_name, p.last_name)), ''), p.email)
                FROM {$parentsTable} p WHERE p.id = {$eventTable}.actor_id LIMIT 1
            )
            WHEN actor_id IS NOT NULL THEN CONCAT(COALESCE(actor_type, ''), ' #', actor_id)
            ELSE {$system}
        END)";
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
