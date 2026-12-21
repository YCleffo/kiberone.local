<?php

namespace backend\controllers;

use app\models\Lesson;
use app\models\LessonsSearch;
use backend\components\crud\CrudGridConfig;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\helpers\Url;

class LessonsController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return Lesson::class;
    }

    protected function crudSearchModelClass(): ?string
    {
        return LessonsSearch::class;
    }

    protected function crudTitle(): string
    {
        return 'Занятия';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить занятие';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Lesson::class);
        return 'Занятие #' . $model->lesson_number . ' (' . $model->starts_at . ')';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Lesson::class);
        return 'Занятие #' . $model->lesson_number . ' (' . $model->starts_at . ')';
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        return Lesson::find()->with(['group', 'groupModule.module', 'tutor']);
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'group_id',
                'label' => 'Группа',
                'value' => static function (Lesson $model): string {
                    return $model->group ? $model->group->name : '-';
                },
            ],
            [
                'attribute' => 'group_module_id',
                'label' => 'Модуль',
                'value' => static function (Lesson $model): string {
                    return $model->groupModule && $model->groupModule->module ? $model->groupModule->module->name : '-';
                },
            ],
            'lesson_number',
            [
                'attribute' => 'starts_at',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
            'status',
        ], true, true, true, static function (string $action, Lesson $model): string {
            return Url::toRoute([$action, 'id' => $model->id]);
        });
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            [
                'attribute' => 'group_id',
                'label' => 'Группа',
                'value' => static function (Lesson $model): string {
                    return $model->group ? $model->group->name : '-';
                },
            ],
            [
                'attribute' => 'group_module_id',
                'label' => 'Модуль',
                'value' => static function (Lesson $model): string {
                    return $model->groupModule && $model->groupModule->module ? $model->groupModule->module->name : '-';
                },
            ],
            'lesson_number',
            'starts_at',
            'ends_at',
            [
                'attribute' => 'tutor_id',
                'label' => 'Тьютор',
                'value' => static function (Lesson $model): string {
                    return $model->tutor ? trim($model->tutor->first_name . ' ' . $model->tutor->last_name) : '-';
                },
            ],
            'status',
            'created_at',
            'updated_at',
        ];
    }

    protected function crudFields(): array
    {
        return [
            'group_id' => [
                'type' => 'textInput',
                'label' => 'ID Группы',
            ],
            'group_module_id' => [
                'type' => 'textInput',
                'label' => 'ID Модуля группы',
            ],
            'lesson_number' => [
                'type' => 'textInput',
                'label' => 'Номер занятия',
            ],
            'starts_at' => [
                'type' => 'textInput',
                'label' => 'Время начала (YYYY-MM-DD HH:MM:SS)',
            ],
            'ends_at' => [
                'type' => 'textInput',
                'label' => 'Время окончания',
            ],
            'tutor_id' => [
                'type' => 'textInput',
                'label' => 'ID Тьютора',
            ],
            'status' => [
                'type' => 'customSelect',
                'label' => 'Статус',
                'items' => [
                    Lesson::STATUS_SCHEDULED => 'Запланировано',
                    Lesson::STATUS_COMPLETED => 'Завершено',
                    Lesson::STATUS_CANCELLED => 'Отменено',
                ],
            ],
        ];
    }
}
