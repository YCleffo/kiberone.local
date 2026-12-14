<?php

namespace backend\services\admin;

use app\models\AdminNotifications;
use app\models\Admins;
use app\models\Groups;
use app\models\Module;
use app\models\Users;
use Yii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\web\ForbiddenHttpException;

final class AdminPanelScopeService
{
    /** @var AdminPanelObjectResolver */
    private AdminPanelObjectResolver $resolver;

    public function __construct(?AdminPanelObjectResolver $resolver = null)
    {
        $this->resolver = $resolver ?: new AdminPanelObjectResolver();
    }

    public function role(Admins $actor): string
    {
        if ($actor->isSuperAdmin()) {
            return 'admin';
        }

        $role = mb_strtolower(trim((string)$actor->role), 'UTF-8');
        if (in_array($role, ['admin', 'администратор', 'superadmin', 'суперадмин'], true)) {
            return 'admin';
        }
        if (in_array($role, ['tutor', 'тьютор'], true)) {
            return 'tutor';
        }
        if (in_array($role, ['assistant', 'ассистент', 'помощник'], true)) {
            return 'assistant';
        }

        return $role;
    }

    /**
     * @return int[]
     */
    public function assigned_group_ids(Admins $actor): array
    {
        $ids = [];
        foreach ($actor->groups as $group) {
            $ids[(int)$group->id] = (int)$group->id;
        }

        if (!$ids) {
            try {
                foreach (
                    Yii::$app->db->createCommand('SELECT group_id FROM admin_group WHERE admin_id = :admin_id')
                        ->bindValue(':admin_id', (int)$actor->id)
                        ->queryColumn() as $group_id
                ) {
                    $ids[(int)$group_id] = (int)$group_id;
                }
            } catch (\Throwable $exception) {
                Yii::warning(['event' => 'admin_panel_group_scope_lookup_failed'], __METHOD__);
            }
        }

        return array_values(array_filter($ids, static fn($id) => (int)$id > 0));
    }

    public function scopeQuery(ActiveQuery $query, Admins $actor, string $controllerId): ActiveQuery
    {
        $role = $this->role($actor);
        if ($role === 'admin') {
            return $query;
        }
        if (!in_array($role, ['tutor', 'assistant'], true)) {
            return $query->andWhere('0=1');
        }

        $group_ids = $this->assigned_group_ids($actor);
        $actorId = (int)$actor->id;

        switch ($controllerId) {
            case 'groups':
                return $this->scopeByGroupColumns($query, Groups::tableName(), ['id'], $group_ids);
            case 'users':
                if (!$group_ids) {
                    return $query->andWhere('0=1');
                }
                return $query->innerJoin('student_group_memberships sgm', 'sgm.student_id = users.id AND sgm.status = "active" AND sgm.left_at IS NULL')
                    ->andWhere(['sgm.group_id' => $group_ids]);
            case 'student-group-memberships':
                return $query->andWhere(['student_group_memberships.group_id' => $group_ids ?: [-1]]);
            case 'group-modules':
                return $query->andWhere(['group_modules.group_id' => $group_ids ?: [-1]]);
            case 'lessons':
                return $query->leftJoin('group_modules', 'group_modules.id = lessons.group_module_id')->andWhere([
                    'or',
                    ['group_modules.group_id' => $group_ids ?: [-1]],
                    ['lessons.tutor_id' => $actorId],
                ]);
            case 'attendance':
                if (!$group_ids) {
                    return $query->andWhere('0=1');
                }
                return $query->innerJoin('lessons', 'lessons.id = attendance.lesson_id')
                    ->innerJoin('group_modules', 'group_modules.id = lessons.group_module_id')
                    ->andWhere(['group_modules.group_id' => $group_ids]);
            case 'homeworks':
                $query->leftJoin('lessons', 'lessons.id = homeworks.lesson_id')
                    ->leftJoin('group_modules', 'group_modules.id = lessons.group_module_id');
                return $query->andWhere([
                    'or',
                    ['group_modules.group_id' => $group_ids ?: [-1]],
                    ['homeworks.author_id' => $actorId],
                ]);
            case 'homework-submissions':
                $query->leftJoin('homework_assignments', 'homework_assignments.id = homework_submissions.homework_assignment_id')
                    ->leftJoin('homeworks', 'homeworks.id = homework_assignments.homework_id')
                    ->leftJoin('lessons', 'lessons.id = homeworks.lesson_id')
                    ->leftJoin('group_modules', 'group_modules.id = lessons.group_module_id');
                return $query->andWhere([
                    'or',
                    ['group_modules.group_id' => $group_ids ?: [-1]],
                    ['homeworks.author_id' => $actorId],
                ]);
            case 'trainer-notes':
                return $query->andWhere([
                    'or',
                    ['trainer_notes.group_id' => $group_ids ?: [-1]],
                    ['trainer_notes.admin_id' => $actorId],
                ]);
            case 'tasks':
                return $query->andWhere(['tasks.admin_id' => $actorId]);
            case 'modules':
                return $query;
            case 'admin-notifications':
                return $this->scopeNotifications($query, $actor);
            case 'parents':
            case 'parent-student':
                $query->joinWith($controllerId === 'parents' ? ['students'] : ['student']);
                return $query->innerJoin('student_group_memberships sgm', 'sgm.student_id = users.id AND sgm.status = "active" AND sgm.left_at IS NULL')
                    ->andWhere(['sgm.group_id' => $group_ids ?: [-1]]);
            case 'trainers':
                return $query;
        }

        return $query->andWhere('0=1');
    }

    public function assertObjectAllowed(Admins $actor, string $controllerId, ActiveRecord $model, string $ability): void
    {
        $role = $this->role($actor);
        if ($role === 'admin') {
            return;
        }

        if (!in_array($role, ['tutor', 'assistant'], true)) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        if ($role === 'assistant' && !in_array($ability, ['read'], true)) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        if (in_array($controllerId, ['trainers', 'modules'], true)) {
            if ($ability === 'read') {
                return;
            }
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        if ($controllerId === 'admin-notifications') {
            $this->assertNotificationAllowed($actor, $model, $ability);
            return;
        }

        if ($controllerId === 'tasks') {
            if (in_array((int)$actor->id, $this->resolver->staffIdsForObject($model), true)) {
                return;
            }
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        $assigned = $this->assigned_group_ids($actor);
        $object_groups = $this->resolver->group_ids_for_object($model);
        if (array_intersect($assigned, $object_groups)) {
            return;
        }

        $staffIds = $this->resolver->staffIdsForObject($model);
        if (in_array((int)$actor->id, $staffIds, true)) {
            return;
        }

        throw new ForbiddenHttpException('Доступ запрещён.');
    }

    public function assertTargetAllowed(Admins $actor, string $controllerId, ActiveRecord $model): void
    {
        $role = $this->role($actor);
        if ($role === 'admin') {
            return;
        }
        if ($role === 'assistant' || !in_array($role, ['tutor'], true)) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        if (in_array($controllerId, ['admin-notifications', 'trainers', 'modules'], true)) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        $assigned = $this->assigned_group_ids($actor);
        $target_groups = $this->resolver->group_ids_for_object($model);
        if ($target_groups && array_diff($target_groups, $assigned)) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        switch ($controllerId) {
            case 'tasks':
                $this->assertDirectStaffTargetIsSelf($actor, $model, ['admin_id'], true);
                return;
            case 'homeworks':
                $this->assertDirectStaffTargetIsSelf($actor, $model, ['author_id'], false);
                return;
            case 'lessons':
                $this->assertDirectStaffTargetIsSelf($actor, $model, ['tutor_id'], false);
                return;
            case 'trainer-notes':
                $this->assertDirectStaffTargetIsSelf($actor, $model, ['admin_id'], true);
                return;
        }

        if (!$target_groups) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }
    }

    /**
     * @param ActiveRecord[] $models
     */
    public function assertBulkAllowed(Admins $actor, string $controllerId, array $models, string $ability): void
    {
        foreach ($models as $model) {
            $this->assertObjectAllowed($actor, $controllerId, $model, $ability);
        }
    }

    public function scopedGroupQuery(Admins $actor): ActiveQuery
    {
        $query = Groups::find()->select(['id', 'name']);
        return $this->scopeQuery($query, $actor, 'groups');
    }

    public function scopedStudentQuery(Admins $actor): ActiveQuery
    {
        $query = Users::find()->select(['id', "CONCAT(last_name, ' ', first_name) AS fullName"]);
        return $this->scopeQuery($query, $actor, 'users');
    }

    public function notificationMarkReadCondition(Admins $actor): array
    {
        if ($this->role($actor) === 'admin') {
            return ['is_read' => 0];
        }

        return [
            'and',
            ['is_read' => 0],
            [
                'or',
                ['recipient_type' => AdminNotifications::RECIPIENT_STAFF, 'recipient_id' => (int)$actor->id],
                ['recipient_type' => AdminNotifications::RECIPIENT_SYSTEM],
            ],
        ];
    }

    private function scopeNotifications(ActiveQuery $query, Admins $actor): ActiveQuery
    {
        return $query->andWhere([
            'or',
            ['recipient_type' => AdminNotifications::RECIPIENT_STAFF, 'recipient_id' => (int)$actor->id],
            ['recipient_type' => AdminNotifications::RECIPIENT_SYSTEM],
        ]);
    }

    private function assertNotificationAllowed(Admins $actor, ActiveRecord $model, string $ability): void
    {
        if ($ability !== 'read') {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }
        if (!$model instanceof AdminNotifications) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }
        if ($model->recipient_type === AdminNotifications::RECIPIENT_SYSTEM) {
            return;
        }
        if ($model->recipient_type === AdminNotifications::RECIPIENT_STAFF && (int)$model->recipient_id === (int)$actor->id) {
            return;
        }

        throw new ForbiddenHttpException('Доступ запрещён.');
    }

    private function assertDirectStaffTargetIsSelf(Admins $actor, ActiveRecord $model, array $attributes, bool $required): bool
    {
        $seen = false;
        foreach ($attributes as $attribute) {
            if (!$model->hasAttribute($attribute) || $model->{$attribute} === null || $model->{$attribute} === '') {
                continue;
            }
            $seen = true;
            if ((int)$model->{$attribute} !== (int)$actor->id) {
                throw new ForbiddenHttpException('Доступ запрещён.');
            }
        }

        if ($required && !$seen) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        return $seen;
    }

    private function scopeByGroupColumns(ActiveQuery $query, string $tableName, array $columns, array $group_ids): ActiveQuery
    {
        if (!$group_ids) {
            return $query->andWhere('0=1');
        }

        $schema = Yii::$app->db->getTableSchema($tableName, true);
        $conditions = ['or'];
        foreach ($columns as $column) {
            if ($schema === null || $schema->getColumn($column) !== null) {
                $conditions[] = [$tableName . '.' . $column => $group_ids];
            }
        }

        if (count($conditions) === 1) {
            return $query->andWhere('0=1');
        }

        return $query->andWhere($conditions);
    }
}
