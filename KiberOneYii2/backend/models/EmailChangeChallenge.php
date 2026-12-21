<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $actor_type
 * @property int $actor_id
 * @property string $new_email_normalized
 * @property string $code_hash
 * @property string $expires_at
 * @property string|null $consumed_at
 * @property string|null $revoked_at
 * @property int $attempts_left
 * @property string|null $resend_after
 * @property string $created_at
 * @property string $updated_at
 * @property string|null $requested_ip_hash
 * @property string|null $active_actor_key
 */
class EmailChangeChallenge extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'email_change_challenge';
    }

    public function rules(): array
    {
        return [
            [['actor_type', 'actor_id', 'new_email_normalized', 'code_hash', 'expires_at'], 'required'],
            [['actor_id', 'attempts_left'], 'integer'],
            [['expires_at', 'consumed_at', 'revoked_at', 'resend_after', 'created_at', 'updated_at'], 'safe'],
            [['actor_type'], 'string', 'max' => 24],
            [['new_email_normalized'], 'string', 'max' => 255],
            [['code_hash', 'requested_ip_hash'], 'string', 'length' => 64],
            [['attempts_left'], 'default', 'value' => 5],
            [['code_hash'], 'unique'],
        ];
    }

    public function fields(): array
    {
        $fields = parent::fields();
        unset($fields['code_hash'], $fields['requested_ip_hash'], $fields['active_actor_key']);

        return $fields;
    }
}
