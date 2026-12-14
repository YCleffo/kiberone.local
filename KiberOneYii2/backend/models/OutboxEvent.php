<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $topic
 * @property string|null $aggregate_type
 * @property string|null $aggregate_id
 * @property string $payload_json
 * @property string $idempotency_key
 * @property string $status
 * @property int $attempts
 * @property string $available_at
 * @property string|null $locked_at
 * @property string|null $processed_at
 * @property string|null $last_error_code
 * @property string $created_at
 * @property string $updated_at
 */
class OutboxEvent extends ActiveRecord
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_DEAD = 'dead';

    public static function tableName()
    {
        return 'outbox_event';
    }

    public function rules()
    {
        return [
            [['topic', 'payload_json', 'idempotency_key'], 'required'],
            [['payload_json'], 'string'],
            [['attempts'], 'integer'],
            [['available_at', 'locked_at', 'processed_at', 'created_at', 'updated_at'], 'safe'],
            [['topic', 'last_error_code'], 'string', 'max' => 128],
            [['aggregate_type'], 'string', 'max' => 64],
            [['aggregate_id'], 'string', 'max' => 128],
            [['idempotency_key'], 'string', 'max' => 190],
            [['status'], 'in', 'range' => [self::STATUS_PENDING, self::STATUS_PROCESSING, self::STATUS_PROCESSED, self::STATUS_FAILED, self::STATUS_DEAD]],
            [['status'], 'default', 'value' => self::STATUS_PENDING],
            [['idempotency_key'], 'unique'],
        ];
    }

    public function setPayload(array $payload): void
    {
        $this->payload_json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function getPayload(): array
    {
        if (is_array($this->payload_json)) {
            return $this->payload_json;
        }

        $decoded = json_decode((string)$this->payload_json, true);

        return is_array($decoded) ? $decoded : [];
    }
}
