<?php

namespace backend\controllers;

use app\models\MessageStatus;
use backend\components\crud\CrudGridConfig;
use backend\components\UserHint;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\helpers\Html;

/**
 * CRUD for MessageStatus model.
 */
class MessageStatusController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return MessageStatus::class;
    }

    protected function crudTitle(): string
    {
        return 'Статусы сообщений';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить статус';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, MessageStatus::class);
        return 'Редактировать статус #' . $model->id;
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, MessageStatus::class);
        return 'Статус #' . $model->id;
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        return MessageStatus::find()->joinWith(['user', 'message']);
    }

    protected function crudSearchColumns(): array
    {
        return [
            'users.first_name',
            'users.last_name',
            'message.encrypted_text',
            'message_status.message_id',
            'message_status.user_id',
        ];
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'message_id',
                'format' => 'raw',
                'value' => static function (MessageStatus $model): string {
                    $message = $model->message;
                    if (!$message) {
                        return '<span class="not-set">-</span>';
                    }

                    return Html::a(
                        Html::encode((string)$message->encrypted_text),
                        ['chat/view', 'id' => (int)$message->chat_id]
                    );
                },
                'label' => 'Сообщение',
            ],
            [
                'attribute' => 'user_id',
                'format' => 'raw',
                'value' => static function (MessageStatus $model): string {
                    return UserHint::widget([
                        'user' => $model->user,
                        'userId' => $model->user_id,
                    ]);
                },
                'label' => 'Ученик',
            ],
            [
                'attribute' => 'is_read',
                'value' => static function (MessageStatus $model): string {
                    return $model->is_read ? 'Да' : 'Нет';
                },
            ],
            'read_at',
        ]);
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        $model = $this->requireCrudModel($model, MessageStatus::class);
        return [
            'id',
            [
                'attribute' => 'message_id',
                'value' => $model->message ? $model->message->encrypted_text : '(не задано)',
                'label' => 'Сообщение',
            ],
            [
                'attribute' => 'user_id',
                'format' => 'raw',
                'value' => static function (MessageStatus $model): string {
                    return UserHint::widget([
                        'user' => $model->user,
                        'userId' => $model->user_id,
                    ]);
                },
                'label' => 'Ученик',
            ],
            [
                'attribute' => 'is_read',
                'value' => $model->is_read ? 'Да' : 'Нет',
                'label' => 'Прочитано',
            ],
            'read_at',
        ];
    }

    protected function crudFields(): array
    {
        return [
            'message_id' => ['type' => 'textInput'],
            'user_id' => ['type' => 'textInput'],
            'is_read' => [
                'type' => 'dropDownList',
                'items' => [
                    1 => 'Да',
                    0 => 'Нет',
                ],
            ],
            'read_at' => ['type' => 'textInput'],
        ];
    }
}
