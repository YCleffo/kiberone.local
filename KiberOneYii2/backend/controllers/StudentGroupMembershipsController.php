<?php

namespace backend\controllers;

use app\models\StudentGroupMembership;
use app\models\StudentGroupMembershipSearch;
use backend\components\crud\CrudGridConfig;
use backend\components\crud\StatusBadge;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\helpers\Url;

class StudentGroupMembershipsController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return StudentGroupMembership::class;
    }

    protected function crudSearchModelClass(): ?string
    {
        return StudentGroupMembershipSearch::class;
    }

    protected function crudTitle(): string
    {
        return 'Состав групп';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить в группу';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, StudentGroupMembership::class);
        return 'Членство #' . $model->id;
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, StudentGroupMembership::class);
        return 'Членство #' . $model->id;
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        return StudentGroupMembership::find()->with(['student', 'group']);
    }

    protected function crudSearchAttribute(): ?string
    {
        return 'q';
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'student_id',
                'label' => 'Ученик',
                'format' => 'raw',
                'value' => static function (StudentGroupMembership $model): string {
                    if (!$model->student) {
                        return '-';
                    }

                    return CrudGridConfig::refLink(
                        trim($model->student->first_name . ' ' . $model->student->last_name),
                        (int)$model->student->id,
                        ['users/view', 'id' => (int)$model->student->id]
                    );
                },
            ],
            [
                'attribute' => 'group_id',
                'label' => 'Группа',
                'format' => 'raw',
                'value' => static function (StudentGroupMembership $model): string {
                    if (!$model->group) {
                        return '-';
                    }

                    return CrudGridConfig::refLink(
                        $model->group->name,
                        (int)$model->group->id,
                        ['groups/view', 'id' => (int)$model->group->id]
                    );
                },
            ],
            [
                'attribute' => 'status',
                'label' => 'Статус',
                'format' => 'raw',
                'value' => static function (StudentGroupMembership $model): string {
                    return StatusBadge::render($model->status, self::statusBadgeMap());
                },
            ],
            'joined_at',
            'left_at',
        ], true, true, true, static function (string $action, StudentGroupMembership $model): string {
            return Url::toRoute([$action, 'id' => $model->id]);
        });
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            [
                'attribute' => 'student_id',
                'label' => 'Ученик',
                'format' => 'raw',
                'value' => static function (StudentGroupMembership $model): string {
                    if (!$model->student) {
                        return '-';
                    }

                    return CrudGridConfig::refLink(
                        trim($model->student->first_name . ' ' . $model->student->last_name),
                        (int)$model->student->id,
                        ['users/view', 'id' => (int)$model->student->id]
                    );
                },
            ],
            [
                'attribute' => 'group_id',
                'label' => 'Группа',
                'format' => 'raw',
                'value' => static function (StudentGroupMembership $model): string {
                    if (!$model->group) {
                        return '-';
                    }

                    return CrudGridConfig::refLink(
                        $model->group->name,
                        (int)$model->group->id,
                        ['groups/view', 'id' => (int)$model->group->id]
                    );
                },
            ],
            [
                'attribute' => 'status',
                'label' => 'Статус',
                'format' => 'raw',
                'value' => static function (StudentGroupMembership $model): string {
                    return StatusBadge::render($model->status, self::statusBadgeMap());
                },
            ],
            'joined_at',
            'left_at',
            'created_at',
            'updated_at',
        ];
    }

    /**
     * Карта статусов членства в группе для плашек: значение => [русская метка, вариант].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private static function statusBadgeMap(): array
    {
        return [
            StudentGroupMembership::STATUS_ACTIVE => ['Активен', 'ok'],
            StudentGroupMembership::STATUS_COMPLETED => ['Завершил', 'info'],
            StudentGroupMembership::STATUS_TRANSFERRED => ['Переведён', 'warn'],
        ];
    }

    protected function crudFields(): array
    {
        return [
            'student_id' => [
                'type' => 'textInput',
                'label' => 'ID Ученика',
            ],
            'group_id' => [
                'type' => 'textInput',
                'label' => 'ID Группы',
            ],
            'status' => [
                'type' => 'customSelect',
                'label' => 'Статус',
                'items' => [
                    StudentGroupMembership::STATUS_ACTIVE => 'Активен',
                    StudentGroupMembership::STATUS_COMPLETED => 'Завершил',
                    StudentGroupMembership::STATUS_TRANSFERRED => 'Переведён',
                ],
            ],
            'joined_at' => [
                'type' => 'textInput',
                'label' => 'Дата вступления',
            ],
            'left_at' => [
                'type' => 'textInput',
                'label' => 'Дата выхода',
            ],
        ];
    }
}
