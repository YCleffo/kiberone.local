<?php

namespace backend\controllers;

use app\models\Chat;
use backend\components\crud\CrudGridConfig;
use Yii;
use yii\db\ActiveRecord;
use yii\helpers\Html;

/**
 * ChatController keeps chat-specific save hooks while rendering through shared CRUD views.
 */
class ChatController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return Chat::class;
    }

    protected function crudTitle(): string
    {
        return 'Чаты';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить чат';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        return 'Редактировать чат';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Chat::class);
        return (string)($model->title ?: ('Чат #' . $model->id));
    }

    protected function crudSearchColumns(): array
    {
        return ['title', 'encryption_key_kid'];
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'is_group',
                'label' => 'Тип чата',
                'value' => static function (Chat $model): string {
                    return (int)$model->is_group === 1 ? 'Группа' : 'Личный';
                },
            ],
            [
                'attribute' => 'title',
                'label' => 'Название',
                'format' => 'raw',
                'value' => static function (Chat $model): string {
                    return Html::a(Html::encode((string)$model->title), ['chat/view', 'id' => (int)$model->id]);
                },
            ],
            [
                'attribute' => 'encryption_key_kid',
                'label' => 'KID ключа',
            ],
            [
                'attribute' => 'created_at',
                'label' => 'Создан',
                'value' => static function (Chat $model): string {
                    return $model->created_at
                        ? Yii::$app->formatter->asDatetime($model->created_at, 'php:d.m.Y H:i')
                        : '(нет)';
                },
            ],
        ], true, true);
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            [
                'attribute' => 'is_group',
                'label' => 'Тип чата',
                'value' => static function (Chat $model): string {
                    return (int)$model->is_group === 1 ? 'Группа' : 'Личный';
                },
            ],
            'title',
            'encryption_key_kid',
            'crypto_version',
            [
                'attribute' => 'created_at',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
            [
                'attribute' => 'updated_at',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
        ];
    }

    protected function crudFields(): array
    {
        return [
            'is_group' => [
                'type' => 'customSelect',
                'label' => 'Тип чата',
                'items' => [
                    0 => 'Личный',
                    1 => 'Группа',
                ],
            ],
            'title' => [
                'type' => 'textInput',
                'label' => 'Название',
                'options' => ['maxlength' => true],
            ],
        ];
    }

    protected function beforeValidateCrudCreate(ActiveRecord $model): void
    {
        if (!$model instanceof Chat) {
            return;
        }

        $this->fillTimestamps($model);

        if (trim((string)$model->encryption_key_ciphertext) === '') {
            $randomKey = base64_encode(Yii::$app->security->generateRandomString(32));
            $model->setPlainEncryptionKeyForStorage($randomKey);
        }
    }

    protected function beforeValidateCrudUpdate(ActiveRecord $model): void
    {
        if ($model instanceof Chat) {
            $this->fillTimestamps($model);
        }
    }

    private function fillTimestamps(Chat $model): void
    {
        $now = date('Y-m-d H:i:s');
        $model->updated_at = $model->updated_at ?: $now;
        $model->created_at = $model->created_at ?: $now;
    }
}
