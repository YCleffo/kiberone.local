<?php

namespace backend\controllers;

use app\models\StudentGroupMembership;
use app\models\StudentGroupMembershipSearch;
use backend\components\crud\CrudGridConfig;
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
        return 'Членство учеников в группах';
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

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'student_id',
                'label' => 'Ученик',
                'value' => static function (StudentGroupMembership $model): string {
                    return $model->student ? ($model->student->first_name . ' ' . $model->student->last_name) : '-';
                },
            ],
            [
                'attribute' => 'group_id',
                'label' => 'Группа',
                'value' => static function (StudentGroupMembership $model): string {
                    return $model->group ? $model->group->name : '-';
                },
            ],
            'status',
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
                'value' => static function (StudentGroupMembership $model): string {
                    return $model->student ? ($model->student->first_name . ' ' . $model->student->last_name) : '-';
                },
            ],
            [
                'attribute' => 'group_id',
                'label' => 'Группа',
                'value' => static function (StudentGroupMembership $model): string {
                    return $model->group ? $model->group->name : '-';
                },
            ],
            'status',
            'joined_at',
            'left_at',
            'created_at',
            'updated_at',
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
