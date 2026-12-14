<?php

namespace backend\controllers;

use app\models\ParentStudent;
use app\models\ParentStudentSearch;
use backend\components\crud\CrudGridConfig;
use yii\db\ActiveRecord;

/**
 * CRUD for ParentStudent model.
 */
class ParentStudentController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return ParentStudent::class;
    }

    protected function crudSearchModelClass(): ?string
    {
        return ParentStudentSearch::class;
    }

    protected function crudSearchAttribute(): ?string
    {
        return 'relation';
    }

    protected function crudTitle(): string
    {
        return 'Связи';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить связь';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, ParentStudent::class);
        return 'Редактировать связь #' . $model->id;
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'parent_id',
                'label' => 'Родитель',
                'value' => static function (ParentStudent $model): string {
                    return $model->parent ? $model->parent->first_name . ' ' . $model->parent->last_name : '-';
                },
            ],
            [
                'attribute' => 'student_id',
                'label' => 'Ученик',
                'value' => static function (ParentStudent $model): string {
                    return $model->student ? $model->student->first_name . ' ' . $model->student->last_name : '-';
                },
            ],
            [
                'attribute' => 'relation',
                'label' => 'Степень родства',
            ],
        ], true, true);
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            'parent_id',
            'student_id',
            'relation:ntext',
        ];
    }

    protected function crudFields(): array
    {
        return [
            'parent_id' => ['type' => 'textInput'],
            'student_id' => ['type' => 'textInput'],
            'relation' => [
                'type' => 'dropDownList',
                'items' => [
                    'мама' => 'мама',
                    'папа' => 'папа',
                    'бабушка' => 'бабушка',
                    'дедушка' => 'дедушка',
                    'опекун' => 'опекун',
                ],
            ],
        ];
    }
}
