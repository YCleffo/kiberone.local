<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $notification_id
 * @property string $recipient_type
 * @property int $recipient_id
 * @property string|null $delivered_at
 * @property string|null $read_at
 * @property string $created_at
 * @property string $updated_at
 *
 * @property AdminNotifications $notification
 */
class NotificationDelivery extends ActiveRecord
{
    public static function tableName()
    {
        return 'notification_delivery';
    }

    public function rules()
    {
        return [
            [['notification_id', 'recipient_type', 'recipient_id'], 'required'],
            [['notification_id', 'recipient_id'], 'integer'],
            [['delivered_at', 'read_at', 'created_at', 'updated_at'], 'safe'],
            [['recipient_type'], 'string', 'max' => 24],
            [['notification_id', 'recipient_type', 'recipient_id'], 'unique', 'targetAttribute' => ['notification_id', 'recipient_type', 'recipient_id']],
            [['notification_id'], 'exist', 'skipOnError' => true, 'targetClass' => AdminNotifications::class, 'targetAttribute' => ['notification_id' => 'id']],
        ];
    }

    public function getNotification()
    {
        return $this->hasOne(AdminNotifications::class, ['id' => 'notification_id']);
    }
}
