<?php

namespace backend\controllers;

use app\models\Module;
use backend\components\crud\CrudGridConfig;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\helpers\Url;

class ModulesController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return Module::class;
    }

    protected function crudTitle(): string
    {
        return 'Модули';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавление модуля';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Module::class);
        return (string)$model->name;
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Module::class);
        return (string)$model->name;
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        return Module::find();
    }

    protected function crudSearchColumns(): array
    {
        return ['name', 'description'];
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            'name',
            'lessons_count',
            'description:ntext',
            'created_at',
        ], true, true, true, static function (string $action, Module $model): string {
            return Url::toRoute([$action, 'id' => $model->id]);
        });
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            'name',
            'lessons_count',
            'description:ntext',
            'created_at',
            'updated_at',
        ];
    }

    protected function crudFields(): array
    {
        return [
            'name' => [
                'type' => 'textInput',
                'label' => 'Название модуля',
                'options' => ['maxlength' => true, 'placeholder' => 'Введите название модуля'],
            ],
            'lessons_count' => [
                'type' => 'textInput',
                'label' => 'Количество занятий',
                'options' => [
                    'type' => 'number',
                    'min' => 1,
                    'max' => 100,
                    'placeholder' => '8',
                ],
            ],
            'description' => [
                'type' => 'textarea',
                'label' => 'Описание',
                'options' => ['rows' => 6, 'placeholder' => 'Описание учебного модуля'],
            ],
        ];
    }
}
