<?php

namespace backend\controllers;

use app\models\Message;
use backend\components\crud\CrudGridConfig;
use backend\components\UserHint;
use Yii;
use yii\db\ActiveRecord;

/**
 * MessageController keeps message-specific sender defaults while rendering through shared CRUD views.
 */
class MessageController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return Message::class;
    }

    protected function crudTitle(): string
    {
        return 'Сообщения';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить сообщение';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        return 'Редактировать сообщение';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Message::class);
        return 'Сообщение #' . $model->id;
    }

    protected function crudSearchColumns(): array
    {
        return ['encrypted_text', 'type'];
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'chat_id',
                'label' => 'ID чата',
            ],
            [
                'attribute' => 'sender_id',
                'label' => 'Отправитель',
                'format' => 'raw',
                'value' => static function (Message $model): string {
                    return UserHint::widget([
                        'userId' => $model->sender_id,
                    ]);
                },
            ],
            [
                'attribute' => 'encrypted_text',
                'label' => 'Текст (зашифрован)',
                'format' => 'ntext',
            ],
            [
                'attribute' => 'type',
                'label' => 'Тип',
            ],
        ], true, true);
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            'chat_id',
            [
                'attribute' => 'sender_id',
                'label' => 'Отправитель',
                'format' => 'raw',
                'value' => static function (Message $model): string {
                    return UserHint::widget([
                        'userId' => $model->sender_id,
                    ]);
                },
            ],
            'encrypted_text:ntext',
            'type',
            'media_url:url',
            [
                'attribute' => 'created_at',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
        ];
    }

    protected function crudFields(): array
    {
        return [
            'chat_id' => [
                'type' => 'textInput',
                'label' => 'ID чата',
            ],
            'encrypted_text' => [
                'type' => 'textarea',
                'label' => 'Текст (зашифрован)',
                'options' => ['rows' => 6],
            ],
            'type' => [
                'type' => 'textInput',
                'label' => 'Тип',
                'options' => ['maxlength' => true],
            ],
        ];
    }

    protected function beforeValidateCrudCreate(ActiveRecord $model): void
    {
        if (!$model instanceof Message) {
            return;
        }

        $model->sender_id = 1000000000 + (int)Yii::$app->user->id;
        $model->created_at = $model->created_at ?: date('Y-m-d H:i:s');
    }
}
