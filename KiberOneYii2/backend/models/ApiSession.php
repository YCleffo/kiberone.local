<?php

namespace app\models;

use yii\db\ActiveRecord;
use yii\db\ActiveQuery;

/**
 * @property int $id
 * @property string $actor_type
 * @property int $actor_id
 * @property string $token_hash
 * @property string $created_at
 * @property string|null $last_used_at
 * @property string $expires_at
 * @property string|null $revoked_at
 * @property string|null $user_agent
 * @property string|null $user_agent_hash
 * @property string|null $device_id_hash
 * @property string|null $device_snapshot_json
 * @property string|null $ip_address
 * @property string|null $ip_hash
 */
class ApiSession extends ActiveRecord
{
    public static function tableName()
    {
        return 'api_session';
    }

    public function rules()
    {
        return [
            [['actor_type', 'actor_id', 'token_hash', 'created_at', 'expires_at'], 'required'],
            [['actor_id'], 'integer'],
            [['created_at', 'last_used_at', 'expires_at', 'revoked_at', 'device_snapshot_json'], 'safe'],
            [['actor_type'], 'string', 'max' => 20],
            [['token_hash'], 'string', 'length' => 64],
            [['token_hash'], 'unique'],
            [['user_agent'], 'string', 'max' => 255],
            [['ip_address'], 'string', 'max' => 45],
            [['user_agent_hash', 'device_id_hash', 'ip_hash'], 'string', 'length' => 64],
        ];
    }

    public static function findActiveByTokenHash(string $tokenHash): ?self
    {
        /** @var self|null $session */
        $session = static::find()
            ->where([
                'token_hash' => $tokenHash,
                'revoked_at' => null,
            ])
            ->andWhere(['>', 'expires_at', date('Y-m-d H:i:s')])
            ->one();

        return $session;
    }

    /** @return ActiveQuery<static> */
    public static function findActiveForActor(string $actorType, int $actorId): ActiveQuery
    {
        return static::find()
            ->where([
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'revoked_at' => null,
            ])
            ->andWhere(['>', 'expires_at', date('Y-m-d H:i:s')]);
    }

    public function fields()
    {
        $fields = parent::fields();
        unset($fields['token_hash'], $fields['user_agent'], $fields['ip_address'], $fields['user_agent_hash'], $fields['device_id_hash'], $fields['device_snapshot_json'], $fields['ip_hash']);

        return $fields;
    }
}
