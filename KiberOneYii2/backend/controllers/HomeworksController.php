<?php

namespace backend\controllers;

use app\models\Homework;
use app\models\HomeworkSearch;
use backend\components\crud\CrudGridConfig;
use yii\db\ActiveRecord;
use yii\helpers\Url;

class HomeworksController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return Homework::class;
    }

    protected function crudSearchModelClass(): ?string
    {
        return HomeworkSearch::class;
    }

    protected function crudSearchAttribute(): ?string
    {
        return 'title';
    }

    protected function crudTitle(): string
    {
        return 'Домашние задания';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить домашнее задание';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        return 'Редактировать домашнее задание';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Homework::class);
        return (string)$model->title;
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            'title',
            [
                'attribute' => 'author_id',
                'label' => 'Автор',
                'value' => static function (Homework $model): string {
                    $author = $model->author;
                    if (!$author) {
                        return '-';
                    }

                    return trim($author->first_name . ' ' . $author->last_name) ?: '-';
                },
            ],
            [
                'attribute' => 'lesson_id',
                'label' => 'Занятие',
                'value' => static function (Homework $model): string {
                    return $model->lesson ? ('Урок #' . $model->lesson->lesson_number . ' (' . $model->lesson->starts_at . ')') : '-';
                },
            ],
            [
                'attribute' => 'group_module_id',
                'label' => 'Модуль группы',
                'value' => static function (Homework $model): string {
                    return $model->groupModule && $model->groupModule->module ? $model->groupModule->module->name : '-';
                },
            ],
            [
                'attribute' => 'deadline_at',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
        ], true, true, true, static function ($action, Homework $model): string {
            return Url::toRoute([$action, 'id' => $model->id]);
        }, null, '<div class="f g12 faic">{view} {update} {delete}</div>');
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            [
                'attribute' => 'author_id',
                'label' => 'Автор (тьютор)',
                'value' => static function (Homework $model): string {
                    $author = $model->author;
                    return $author ? trim($author->first_name . ' ' . $author->last_name) : '-';
                },
            ],
            [
                'attribute' => 'lesson_id',
                'label' => 'Занятие',
                'value' => static function (Homework $model): string {
                    return $model->lesson ? ('Урок #' . $model->lesson->lesson_number . ' (' . $model->lesson->starts_at . ')') : '-';
                },
            ],
            [
                'attribute' => 'group_module_id',
                'label' => 'Модуль группы',
                'value' => static function (Homework $model): string {
                    return $model->groupModule && $model->groupModule->module ? $model->groupModule->module->name : '-';
                },
            ],
            'title',
            'description:ntext',
            [
                'attribute' => 'created_at',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
            [
                'attribute' => 'deadline_at',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
        ];
    }

    protected function crudFields(): array
    {
        return [
            'author_id' => [
                'type' => 'textInput',
                'label' => 'Автор (ID)',
            ],
            'lesson_id' => [
                'type' => 'textInput',
                'label' => 'Занятие (ID)',
            ],
            'group_module_id' => [
                'type' => 'textInput',
                'label' => 'Модуль группы (ID)',
            ],
            'title' => [
                'type' => 'textInput',
                'label' => 'Название ДЗ',
                'options' => ['maxlength' => true],
            ],
            'description' => [
                'type' => 'textarea',
                'label' => 'Описание ДЗ',
                'options' => ['rows' => 6],
            ],
            'deadline_at' => [
                'type' => 'textInput',
                'label' => 'Крайний срок',
            ],
        ];
    }
}
