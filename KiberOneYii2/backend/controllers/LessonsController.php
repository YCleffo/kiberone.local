<?php

namespace backend\controllers;

use app\models\Lesson;
use app\models\LessonsSearch;
use backend\components\crud\CrudGridConfig;
use backend\components\crud\StatusBadge;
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
                'format' => 'raw',
                'value' => static function (Lesson $model): string {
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
                'attribute' => 'group_module_id',
                'label' => 'Модуль',
                'format' => 'raw',
                'value' => static function (Lesson $model): string {
                    if (!$model->groupModule || !$model->groupModule->module) {
                        return '-';
                    }

                    return CrudGridConfig::refLink(
                        $model->groupModule->module->name,
                        (int)$model->groupModule->module->id,
                        ['modules/view', 'id' => (int)$model->groupModule->module->id]
                    );
                },
            ],
            'lesson_number',
            [
                'attribute' => 'starts_at',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
            [
                'attribute' => 'status',
                'label' => 'Статус',
                'format' => 'raw',
                'value' => static function (Lesson $model): string {
                    return StatusBadge::render($model->status, self::statusBadgeMap());
                },
            ],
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
                'format' => 'raw',
                'value' => static function (Lesson $model): string {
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
                'attribute' => 'group_module_id',
                'label' => 'Модуль',
                'format' => 'raw',
                'value' => static function (Lesson $model): string {
                    if (!$model->groupModule || !$model->groupModule->module) {
                        return '-';
                    }

                    return CrudGridConfig::refLink(
                        $model->groupModule->module->name,
                        (int)$model->groupModule->module->id,
                        ['modules/view', 'id' => (int)$model->groupModule->module->id]
                    );
                },
            ],
            'lesson_number',
            'starts_at',
            'ends_at',
            [
                'attribute' => 'tutor_id',
                'label' => 'Тьютор',
                'format' => 'raw',
                'value' => static function (Lesson $model): string {
                    if (!$model->tutor) {
                        return '-';
                    }

                    return CrudGridConfig::refLink(
                        trim($model->tutor->first_name . ' ' . $model->tutor->last_name),
                        (int)$model->tutor->id,
                        ['admins/view', 'id' => (int)$model->tutor->id]
                    );
                },
            ],
            [
                'attribute' => 'status',
                'label' => 'Статус',
                'format' => 'raw',
                'value' => static function (Lesson $model): string {
                    return StatusBadge::render($model->status, self::statusBadgeMap());
                },
            ],
            'created_at',
            'updated_at',
        ];
    }

    /**
     * Карта статусов занятия для плашек: значение => [русская метка, вариант].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private static function statusBadgeMap(): array
    {
        return [
            Lesson::STATUS_SCHEDULED => ['Запланировано', 'info'],
            Lesson::STATUS_COMPLETED => ['Проведено', 'ok'],
            Lesson::STATUS_CANCELLED => ['Отменено', 'bad'],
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
                    Lesson::STATUS_COMPLETED => 'Проведено',
                    Lesson::STATUS_CANCELLED => 'Отменено',
                ],
            ],
        ];
    }
}
