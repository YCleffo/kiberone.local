<?php

namespace app\models;

use app\models\query\AuthEmailChallengeQuery;
use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $actor_type
 * @property int $actor_id
 * @property string $email_normalized
 * @property string $code_hash
 * @property string $expires_at
 * @property int $attempts_left
 * @property string|null $resend_after
 * @property string|null $consumed_at
 * @property string $created_at
 * @property string|null $request_ip_hash
 */
class AuthEmailChallenge extends ActiveRecord
{
    public const SCENARIO_CREATE = 'create';
    public const SCENARIO_CONSUME = 'consume';

    public const ACTOR_STAFF = 'staff';
    public const ACTOR_STUDENT = 'student';
    public const ACTOR_PARENT = 'parent';

    public static function tableName(): string
    {
        return 'auth_email_challenge';
    }

    /** @return AuthEmailChallengeQuery */
    public static function find()
    {
        return new AuthEmailChallengeQuery(static::class);
    }

    public function rules(): array
    {
        return [
            [['actor_type', 'actor_id', 'email_normalized', 'code_hash', 'expires_at'], 'required'],
            [['actor_id', 'attempts_left'], 'integer'],
            [['expires_at', 'resend_after', 'consumed_at', 'created_at'], 'safe'],
            [['actor_type'], 'in', 'range' => [self::ACTOR_STAFF, self::ACTOR_STUDENT, self::ACTOR_PARENT]],
            [['email_normalized'], 'string', 'max' => 190],
            [['code_hash', 'request_ip_hash'], 'string', 'length' => 64],
            [['attempts_left'], 'default', 'value' => 5],
        ];
    }

    public function scenarios(): array
    {
        $scenarios = parent::scenarios();
        $scenarios[self::SCENARIO_CREATE] = [
            'actor_type',
            'actor_id',
            'email_normalized',
            'code_hash',
            'expires_at',
            'attempts_left',
            'resend_after',
            'request_ip_hash',
        ];
        $scenarios[self::SCENARIO_CONSUME] = ['attempts_left', 'consumed_at'];

        return $scenarios;
    }

    public function getStaff(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Admins::class, ['id' => 'actor_id']);
    }

    public function getStudent(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Users::class, ['id' => 'actor_id']);
    }

    public function getParent(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Parents::class, ['id' => 'actor_id']);
    }

    public function fields(): array
    {
        $fields = parent::fields();
        unset($fields['code_hash'], $fields['request_ip_hash']);

        return $fields;
    }
}
