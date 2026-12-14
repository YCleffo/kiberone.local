<?php

namespace backend\controllers;

use app\models\Trainers;
use app\models\TrainersSearch;
use backend\components\crud\CrudGridConfig;
use yii\db\ActiveRecord;

/**
 * CRUD for Trainers model.
 */
class TrainersController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return Trainers::class;
    }

    protected function crudSearchModelClass(): ?string
    {
        return TrainersSearch::class;
    }

    protected function crudSearchAttribute(): ?string
    {
        return 'name';
    }

    protected function crudTitle(): string
    {
        return 'Тренеры';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить тренера';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Trainers::class);
        return 'Редактировать тренера: ' . $model->name;
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            'name',
            'value',
            'url:url',
            [
                'attribute' => 'is_active',
                'value' => static function (Trainers $model): string {
                    return (int) $model->is_active === 1 ? 'Да' : 'Нет';
                },
                'label' => 'Активен',
            ],
        ], true, true);
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            'name',
            'value',
            'url:url',
            'is_active',
            'created_at',
            'updated_at',
        ];
    }

    protected function crudFields(): array
    {
        return [
            'name' => ['type' => 'textInput', 'options' => ['maxlength' => true]],
            'value' => ['type' => 'textInput', 'options' => ['maxlength' => true]],
            'url' => ['type' => 'textInput', 'options' => ['maxlength' => true]],
            'is_active' => [
                'type' => 'dropDownList',
                'items' => [
                    1 => 'Да',
                    0 => 'Нет',
                ],
            ],
        ];
    }
}
