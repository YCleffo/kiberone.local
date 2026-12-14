<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "admin_notifications".
 *
 * @property int $id
 * @property string $type
 * @property string|null $payload
 * @property string|null $recipient_type
 * @property int|null $recipient_id
 * @property int|null $is_read
 * @property string|null $read_at
 * @property string|null $created_at
 *
 * @property NotificationDelivery[] $deliveries
 */
class AdminNotifications extends \yii\db\ActiveRecord
{
    const TYPE_PARENT_REGISTERED = 'parent_registered';
    const TYPE_PARENT_LINKED     = 'parent_linked';
    const TYPE_PARENT_REJECTED   = 'parent_rejected';

    public const RECIPIENT_ADMIN = 'admin';
    public const RECIPIENT_STAFF = 'staff';
    public const RECIPIENT_SYSTEM = 'system';

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'admin_notifications';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['type'], 'required'],
            [['payload', 'created_at', 'read_at'], 'safe'],
            [['is_read', 'recipient_id'], 'integer'],
            [['type'], 'string', 'max' => 50],
            [['recipient_type'], 'string', 'max' => 24],
            [['recipient_type'], 'in', 'range' => [self::RECIPIENT_ADMIN, self::RECIPIENT_STAFF, self::RECIPIENT_SYSTEM]],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id'         => 'ID',
            'type'       => 'Тип',
            'payload'    => 'Данные',
            'recipient_type' => 'Тип получателя',
            'recipient_id' => 'ID получателя',
            'is_read'    => 'Прочитано',
            'read_at'    => 'Прочитано в',
            'created_at' => 'Создано',
        ];
    }

    /**
     * Создаёт уведомление для всех админов
     */
    public static function push(string $type, array $payload = [], ?string $recipientType = null, ?int $recipientId = null): void
    {
        $notification = new self();
        $notification->type    = $type;
        $notification->payload = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $notification->is_read = 0;
        if ($recipientType !== null && $notification->hasAttribute('recipient_type')) {
            $notification->recipient_type = $recipientType;
        }
        if ($recipientId !== null && $notification->hasAttribute('recipient_id')) {
            $notification->recipient_id = $recipientId;
        }
        $notification->save(false);
    }

    public function getDeliveries()
    {
        return $this->hasMany(NotificationDelivery::class, ['notification_id' => 'id']);
    }

    public function markRead(?string $timestamp = null): void
    {
        $this->is_read = 1;
        if ($this->hasAttribute('read_at')) {
            $this->read_at = $timestamp ?: date('Y-m-d H:i:s');
        }
    }

    /**
     * Человекочитаемый payload
     */
    public function getPayloadData(): array
    {
        if (is_array($this->payload)) {
            return $this->payload;
        }
        return $this->payload ? (array) json_decode((string)$this->payload, true) : [];
    }

    /**
     * Число непрочитанных
     */
    public static function unreadCount(): int
    {
        try {
            return (int) static::find()->where(['is_read' => 0])->count();
        } catch (\Throwable $exception) {
            Yii::warning(['event' => 'admin_notifications_unread_count_failed'], __METHOD__);
            return 0;
        }
    }
}
