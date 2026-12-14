<?php

namespace backend\controllers;

use app\models\AdminNotifications;
use app\models\AdminNotificationsSearch;
use backend\components\crud\CrudGridConfig;
use backend\services\audit\AuditService;
use Yii;
use yii\db\ActiveRecord;
use yii\db\Expression;

/**
 * CRUD for AdminNotifications model.
 */
class AdminNotificationsController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return AdminNotifications::class;
    }

    protected function crudSearchModelClass(): ?string
    {
        return AdminNotificationsSearch::class;
    }

    protected function crudSearchAttribute(): ?string
    {
        return 'type';
    }

    protected function crudTitle(): string
    {
        return 'Уведомления';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить уведомление';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, AdminNotifications::class);
        return 'Редактировать уведомление #' . $model->id;
    }

    protected function crudHeaderParams(): array
    {
        return [
            'showAdd' => false,
            'showSearch' => true,
        ];
    }

    protected function crudGridOptions(): array
    {
        return [
            'rowOptions' => static function (AdminNotifications $model): array {
                return $model->is_read ? [] : ['class' => 'row-unread'];
            },
        ];
    }

    protected function beforeCrudIndex(): void
    {
        $marked = $this->markUnreadAsRead();
        if ($marked > 0) {
            (new AuditService())->record('notification.read', 'success', [
                'subject_type' => 'admin_notifications',
                'metadata' => ['count' => $marked],
            ]);
        }
    }

    protected function crudColumns(): array
    {
        return [
            CrudGridConfig::serialColumn(),
            'id',
            [
                'attribute' => 'type',
                'label' => 'Тип',
                'value' => static function (AdminNotifications $model): string {
                    $types = [
                        AdminNotifications::TYPE_PARENT_REGISTERED => 'Новый родитель',
                        AdminNotifications::TYPE_PARENT_LINKED => 'Родитель привязан',
                        AdminNotifications::TYPE_PARENT_REJECTED => 'Заявка отклонена',
                    ];

                    return $types[$model->type] ?? $model->type;
                },
            ],
            [
                'label' => 'Данные',
                'value' => static function (AdminNotifications $model): string {
                    $data = $model->getPayloadData();
                    $parts = [];
                    if (!empty($data['name'])) {
                        $parts[] = 'ФИО: ' . $data['name'];
                    }
                    if (!empty($data['email'])) {
                        $parts[] = 'Email: ' . $data['email'];
                    }
                    if (!empty($data['phone'])) {
                        $parts[] = 'Тел: ' . $data['phone'];
                    }
                    if (!empty($data['hint'])) {
                        $parts[] = 'Ребенок: ' . $data['hint'];
                    }

                    return implode(' | ', $parts) ?: '-';
                },
            ],
            [
                'attribute' => 'is_read',
                'label' => 'Прочитано',
                'value' => static function (AdminNotifications $model): string {
                    return $model->is_read ? 'Да' : 'Нет';
                },
                'contentOptions' => static function (AdminNotifications $model): array {
                    return ['class' => $model->is_read ? '' : 'admin-notification-unread'];
                },
            ],
            [
                'attribute' => 'recipient_type',
                'label' => 'Получатель',
                'value' => static function (AdminNotifications $model): string {
                    return $model->recipient_type ?: 'Все админы';
                },
            ],
            [
                'attribute' => 'recipient_id',
                'label' => 'ID получателя',
            ],
            [
                'attribute' => 'read_at',
                'label' => 'Прочитано в',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
            [
                'attribute' => 'created_at',
                'label' => 'Создано',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
            CrudGridConfig::actionColumn(null, '<div class="f g24">{view} {delete}</div>'),
        ];
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            'type',
            'payload:ntext',
            'recipient_type',
            'recipient_id',
            'is_read',
            'read_at',
            'created_at',
        ];
    }

    protected function crudFields(): array
    {
        return [
            'type' => ['type' => 'textInput', 'options' => ['maxlength' => true]],
            'payload' => ['type' => 'textarea'],
            'recipient_type' => [
                'type' => 'dropDownList',
                'items' => [
                    AdminNotifications::RECIPIENT_ADMIN => 'Админ',
                    AdminNotifications::RECIPIENT_STAFF => 'Сотрудник',
                    AdminNotifications::RECIPIENT_SYSTEM => 'Система',
                ],
            ],
            'recipient_id' => ['type' => 'textInput'],
            'is_read' => [
                'type' => 'dropDownList',
                'items' => [
                    0 => 'Нет',
                    1 => 'Да',
                ],
            ],
            'read_at' => ['type' => 'textInput'],
            'created_at' => ['type' => 'textInput'],
        ];
    }

    private function markUnreadAsRead(): int
    {
        $attributes = ['is_read' => 1];
        $schema = Yii::$app->db->getTableSchema(AdminNotifications::tableName(), true);
        if ($schema !== null && $schema->getColumn('read_at') !== null) {
            $attributes['read_at'] = new Expression('NOW(6)');
        }

        return (int) AdminNotifications::updateAll(
            $attributes,
            $this->adminPanelScope()->notificationMarkReadCondition($this->currentAdmin())
        );
    }
}
