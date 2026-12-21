<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $request_id
 * @property string $occurred_at
 * @property string $event_type
 * @property string $result
 * @property string|null $actor_type
 * @property int|null $actor_id
 * @property string|null $identifier_hash
 * @property string|null $ip_hash
 * @property string|null $user_agent_hash
 * @property string|null $route
 * @property string|null $metadata_json
 * @property string $created_at
 */
class SecurityEvent extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'security_event';
    }

    public function rules(): array
    {
        return [
            [['request_id', 'occurred_at', 'event_type', 'result'], 'required'],
            [['occurred_at', 'created_at'], 'safe'],
            [['actor_id'], 'integer'],
            [['metadata_json'], 'string'],
            [['request_id'], 'string', 'max' => 64],
            [['event_type'], 'string', 'max' => 128],
            [['result'], 'string', 'max' => 16],
            [['actor_type'], 'string', 'max' => 24],
            [['identifier_hash', 'ip_hash', 'user_agent_hash'], 'string', 'length' => 64],
            [['route'], 'string', 'max' => 190],
        ];
    }
}
