<?php

namespace backend\controllers;

use app\models\Attendance;
use app\models\Trainers;
use app\models\TypingRecords;
use backend\components\crud\RecordAuthorshipConfig;
use Yii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;

class TypingRecordsController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return TypingRecords::class;
    }

    protected function crudTitle(): string
    {
        return 'Рекорды';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить рекорд';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        return 'Редактировать рекорд';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, TypingRecords::class);
        return 'Рекорд #' . $model->id;
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        return TypingRecords::find()
            ->with(['attendance.student', 'trainer', 'createdByStaff', 'updatedByStaff']);
    }

    protected function crudSearchColumns(): array
    {
        return ['typed_word'];
    }

    protected function crudDataProviderConfig(): array
    {
        return [
            'sort' => [
                'defaultOrder' => [
                    'id' => SORT_DESC,
                ],
            ],
        ];
    }

    protected function crudColumns(): array
    {
        return [
            'id',
            [
                'attribute' => 'attendance_id',
                'label' => 'Посещаемость',
                'format' => 'raw',
                'value' => static function (TypingRecords $model): string {
                    $student = $model->attendance?->student;
                    $name = $student ? trim($student->first_name . ' ' . $student->last_name) : '';
                    return $name !== '' ? \yii\helpers\Html::encode($name) : '#' . (int)$model->attendance_id;
                },
            ],
            [
                'attribute' => 'trainer_id',
                'label' => 'Тренажер',
                'value' => static function (TypingRecords $model): string {
                    return $model->trainer?->name ?: '#' . (int)$model->trainer_id;
                },
            ],
            'typing_time',
            'typing_speed',
            'typing_accuracy',
            'typed_word',
            ...RecordAuthorshipConfig::gridColumns(),
        ];
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            [
                'attribute' => 'attendance_id',
                'label' => 'Посещаемость',
                'value' => static function (TypingRecords $model): string {
                    $student = $model->attendance?->student;
                    return $student ? trim($student->first_name . ' ' . $student->last_name) : '#' . (int)$model->attendance_id;
                },
            ],
            [
                'attribute' => 'trainer_id',
                'label' => 'Тренажер',
                'value' => static function (TypingRecords $model): string {
                    return $model->trainer?->name ?: '#' . (int)$model->trainer_id;
                },
            ],
            'typing_time',
            'typing_speed',
            'typing_accuracy',
            'typing_typed',
            'typed_word',
            ...RecordAuthorshipConfig::detailAttributes(),
        ];
    }

    protected function crudFields(): array
    {
        return [
            'attendance_id' => [
                'type' => 'customSelect',
                'label' => 'Посещаемость',
                'items' => ['' => 'Выберите запись'] + $this->attendanceItems(),
            ],
            'trainer_id' => [
                'type' => 'customSelect',
                'label' => 'Тренажер',
                'items' => ['' => 'Выберите тренажер'] + ArrayHelper::map(Trainers::find()->orderBy(['name' => SORT_ASC])->all(), 'id', 'name'),
            ],
            'typing_time' => [
                'type' => 'textInput',
                'label' => 'Время',
                'options' => ['placeholder' => '1:00'],
            ],
            'typing_speed' => [
                'type' => 'textInput',
                'label' => 'Скорость (знаков в мин)',
                'options' => ['placeholder' => '0'],
            ],
            'typing_accuracy' => [
                'type' => 'textInput',
                'label' => 'Точность (%)',
                'options' => ['placeholder' => '100'],
            ],
            'typing_typed' => [
                'type' => 'textInput',
                'label' => 'Набрано',
            ],
            'typed_word' => [
                'type' => 'textInput',
                'label' => 'Кол-во слов',
                'options' => ['placeholder' => '0'],
            ],
        ];
    }

    protected function prepareCrudCreateModel(ActiveRecord $model): void
    {
        $this->fillDefaults($model);
    }

    protected function beforeValidateCrudCreate(ActiveRecord $model): void
    {
        $this->fillDefaults($model);
    }

    private function fillDefaults(ActiveRecord $model): void
    {
        if ($model instanceof TypingRecords) {
            $model->created_at = $model->created_at ?: date('Y-m-d H:i:s');
        }
    }

    private function attendanceItems(): array
    {
        $rows = Attendance::find()->with(['student'])->orderBy(['id' => SORT_DESC])->limit(200)->all();
        $items = [];
        foreach ($rows as $row) {
            $student = $row->student;
            $label = $student ? trim($student->first_name . ' ' . $student->last_name) : 'Ученик';
            $items[(string)$row->id] = $label . ' — запись #' . $row->id;
        }
        return $items;
    }
}
