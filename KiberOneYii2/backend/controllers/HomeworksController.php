<?php

namespace backend\controllers;

use app\models\Homework;
use app\models\HomeworkSearch;
use backend\components\crud\CrudGridConfig;
use backend\services\homework\HomeworkService;
use Yii;
use yii\db\ActiveRecord;
use yii\helpers\Url;

class HomeworksController extends AdminCrudController
{
    /**
     * @return string|\yii\web\Response
     */
    public function actionCreate()
    {
        if (!$this->request->isPost) {
            return parent::actionCreate();
        }

        $model = new Homework();
        if ($this->loadCrudModel($model)) {
            $this->assertAdminPanelTargetAllowed($model);
            if ($model->validate()) {
                $result = (new HomeworkService())->createForStaff(
                    $this->currentAdmin(),
                    $model->getAttributes(['lesson_id', 'title', 'description', 'deadline_at']),
                    [],
                    (int)$model->author_id
                );
                if ($result['success'] ?? false) {
                    $created = Homework::findOne((int)$result['homework']['id']);
                    $this->recordCrudAudit('create', $created, ['metadata' => ['attributes' => $created->attributes]]);
                    Yii::$app->session->setFlash('success', 'Домашнее задание создано.');
                    return $this->redirectToCrudView($created);
                }
                $model->addError('title', (string)($result['message'] ?? 'Не удалось создать домашнее задание.'));
            }
        }

        return $this->render('create', [
            'model' => $model,
            'fields' => $this->crudFields(),
            'title' => $this->crudCreateTitle(),
        ]);
    }

    protected function loadCrudModel(ActiveRecord $model): bool
    {
        if (!parent::loadCrudModel($model)) {
            return false;
        }
        if (!$model->isNewRecord && (int)$model->lesson_id !== (int)$model->getOldAttribute('lesson_id')) {
            $model->addError('lesson_id', 'Нельзя изменить занятие домашнего задания.');
            return false;
        }
        return true;
    }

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
                'format' => 'raw',
                'value' => static function (Homework $model): string {
                    $author = $model->author;
                    if (!$author) {
                        return '-';
                    }

                    return CrudGridConfig::refLink(
                        trim($author->first_name . ' ' . $author->last_name),
                        (int)$author->id,
                        ['admins/view', 'id' => (int)$author->id]
                    );
                },
            ],
            [
                'attribute' => 'lesson_id',
                'label' => 'Занятие',
                'format' => 'raw',
                'value' => static function (Homework $model): string {
                    if (!$model->lesson) {
                        return '-';
                    }

                    return CrudGridConfig::refLink(
                        'Урок #' . $model->lesson->lesson_number . ' (' . $model->lesson->starts_at . ')',
                        (int)$model->lesson->id,
                        ['lessons/view', 'id' => (int)$model->lesson->id]
                    );
                },
            ],
            [
                'label' => 'Модуль группы',
                'format' => 'raw',
                'value' => static function (Homework $model): string {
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
            [
                'attribute' => 'deadline_at',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
        ], true, true, true, static function (string $action, Homework $model): string {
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
