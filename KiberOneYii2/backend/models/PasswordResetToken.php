<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $actor_type
 * @property int $actor_id
 * @property string $token_hash
 * @property string $expires_at
 * @property string|null $consumed_at
 * @property string|null $revoked_at
 * @property string $created_at
 * @property string|null $requested_ip_hash
 * @property string|null $requested_user_agent_hash
 * @property string|null $active_actor_key
 */
class PasswordResetToken extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'password_reset_token';
    }

    public function rules(): array
    {
        return [
            [['actor_type', 'actor_id', 'token_hash', 'expires_at'], 'required'],
            [['actor_id'], 'integer'],
            [['expires_at', 'consumed_at', 'revoked_at', 'created_at'], 'safe'],
            [['actor_type'], 'string', 'max' => 24],
            [['token_hash', 'requested_ip_hash', 'requested_user_agent_hash'], 'string', 'length' => 64],
            [['token_hash'], 'unique'],
        ];
    }

    public function fields(): array
    {
        $fields = parent::fields();
        unset($fields['token_hash'], $fields['requested_ip_hash'], $fields['requested_user_agent_hash'], $fields['active_actor_key']);

        return $fields;
    }
}
