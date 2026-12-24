<?php

namespace backend\controllers;

use app\models\AdminNotifications;
use app\models\AdminNotificationsSearch;
use app\models\Admins;
use app\models\Parents;
use app\models\Users;
use backend\components\crud\CrudGridConfig;
use backend\components\crud\StatusBadge;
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
                    return self::typeLabel($model->type);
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
                'label' => 'Тип получателя',
                'value' => static function (AdminNotifications $model): string {
                    return self::recipientTypeLabel($model->recipient_type);
                },
            ],
            [
                'attribute' => 'recipient_id',
                'label' => 'Получатель',
                'format' => 'raw',
                'value' => static function (AdminNotifications $model): string {
                    return self::recipientLink($model->recipient_type, $model->recipient_id);
                },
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
            [
                'attribute' => 'type',
                'label' => 'Тип',
                'value' => static function (AdminNotifications $model): string {
                    return self::typeLabel($model->type);
                },
            ],
            'payload:ntext',
            [
                'attribute' => 'recipient_type',
                'label' => 'Получатель',
                'value' => static function (AdminNotifications $model): string {
                    return self::recipientTypeLabel($model->recipient_type);
                },
            ],
            'recipient_id',
            [
                'attribute' => 'is_read',
                'label' => 'Прочитано',
                'format' => 'raw',
                'value' => static function (AdminNotifications $model): string {
                    return (int)$model->is_read === 1
                        ? StatusBadge::html('Да', 'ok')
                        : StatusBadge::html('Нет', 'warn');
                },
            ],
            'read_at',
            'created_at',
        ];
    }

    /**
     * Русская метка типа уведомления; неизвестный тип показывается как есть.
     */
    private static function typeLabel(?string $type): string
    {
        $types = [
            AdminNotifications::TYPE_PARENT_REGISTERED => 'Новый родитель',
            AdminNotifications::TYPE_PARENT_LINKED => 'Родитель привязан',
            AdminNotifications::TYPE_PARENT_REJECTED => 'Заявка отклонена',
            AdminNotifications::TYPE_HOMEWORK_CREATED => 'Новое задание',
            AdminNotifications::TYPE_HOMEWORK_CHECKED => 'Задание проверено',
            AdminNotifications::TYPE_HOMEWORK_DEADLINE => 'Напоминание о дедлайне',
        ];

        return $types[(string)$type] ?? (string)$type;
    }

    /**
     * Русская метка типа получателя; пустое значение — «Все админы»,
     * неизвестный тип показывается как есть.
     */
    /**
     * Получатель уведомления: данные ссылкой, идентификатор рядом.
     */
    private static function recipientLink(?string $recipientType, $recipientId): string
    {
        $id = (int)$recipientId;
        if ($id <= 0) {
            return '<span class="not-set">-</span>';
        }

        switch ($recipientType) {
            case AdminNotifications::RECIPIENT_ADMIN:
            case AdminNotifications::RECIPIENT_STAFF:
                $model = Admins::findOne($id);
                $url = ['admins/view', 'id' => $id];
                break;
            case AdminNotifications::RECIPIENT_STUDENT:
                $model = Users::findOne($id);
                $url = ['users/view', 'id' => $id];
                break;
            case AdminNotifications::RECIPIENT_PARENT:
                $model = Parents::findOne($id);
                $url = ['parents/view', 'id' => $id];
                break;
            default:
                return '<span class="not-set">-</span>';
        }

        if (!$model) {
            return '<span class="not-set">-</span>';
        }

        return CrudGridConfig::refLink(trim($model->first_name . ' ' . $model->last_name), $id, $url);
    }

    private static function recipientTypeLabel(?string $recipientType): string
    {
        if ($recipientType === null || $recipientType === '') {
            return 'Все админы';
        }

        $labels = [
            AdminNotifications::RECIPIENT_ADMIN => 'Админ',
            AdminNotifications::RECIPIENT_STAFF => 'Сотрудник',
            AdminNotifications::RECIPIENT_SYSTEM => 'Система',
            AdminNotifications::RECIPIENT_STUDENT => 'Ученик',
            AdminNotifications::RECIPIENT_PARENT => 'Родитель',
        ];

        return $labels[$recipientType] ?? $recipientType;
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
