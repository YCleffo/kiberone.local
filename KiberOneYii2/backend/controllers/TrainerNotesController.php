<?php

namespace backend\controllers;

use app\models\TrainerNotes;
use app\models\TrainerNotesSearch;
use backend\components\crud\CrudGridConfig;
use yii\db\ActiveRecord;

/**
 * CRUD for TrainerNotes model.
 */
class TrainerNotesController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return TrainerNotes::class;
    }

    protected function crudSearchModelClass(): ?string
    {
        return TrainerNotesSearch::class;
    }

    protected function crudSearchAttribute(): ?string
    {
        return 'note';
    }

    protected function crudTitle(): string
    {
        return 'Заметки';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить заметку';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, TrainerNotes::class);
        return 'Редактировать заметку #' . $model->id;
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'student_id',
                'label' => 'Ученик',
                'value' => static function (TrainerNotes $model): string {
                    return $model->student ? $model->student->first_name . ' ' . $model->student->last_name : '-';
                },
            ],
            [
                'attribute' => 'group_id',
                'label' => 'Группа',
                'value' => static function (TrainerNotes $model): string {
                    return $model->group ? $model->group->name : '-';
                },
            ],
            [
                'attribute' => 'date',
                'label' => 'Дата занятия',
                'format' => ['date', 'php:d.m.Y'],
            ],
            [
                'attribute' => 'note',
                'label' => 'Заметка',
                'format' => 'ntext',
                'contentOptions' => ['class' => 'trainer-note-cell'],
            ],
            [
                'attribute' => 'admin_id',
                'label' => 'Тьютор',
                'value' => static function (TrainerNotes $model): string {
                    return $model->admin ? $model->admin->first_name . ' ' . $model->admin->last_name : '-';
                },
            ],
        ], true, true);
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            'student_id',
            'group_id',
            'date:date',
            'note:ntext',
            'admin_id',
            'created_at',
            'updated_at',
        ];
    }

    protected function crudFields(): array
    {
        return [
            'student_id' => ['type' => 'textInput'],
            'group_id' => ['type' => 'textInput'],
            'date' => ['type' => 'textInput'],
            'note' => ['type' => 'textarea'],
            'admin_id' => ['type' => 'textInput'],
        ];
    }
}
