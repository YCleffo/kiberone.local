<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "parent_invites".
 *
 * @property int $id
 * @property string|null $code
 * @property string|null $token_hash
 * @property int $student_id
 * @property int $created_by admin_id
 * @property int|null $used_by parent_id
 * @property string|null $used_at
 * @property string|null $revoked_at
 * @property string|null $consumed_at
 * @property int|null $attempts_left
 * @property string $expires_at
 *
 * @property Admins $createdBy
 * @property Users $student
 */
class ParentInvites extends \yii\db\ActiveRecord
{
    public const SCENARIO_GENERATE = 'generate';

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'parent_invites';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['student_id', 'created_by', 'expires_at'], 'required'],
            [['code'], 'required', 'except' => self::SCENARIO_GENERATE],
            [['token_hash'], 'required', 'on' => self::SCENARIO_GENERATE],
            [['student_id', 'created_by', 'used_by', 'attempts_left'], 'integer'],
            [['used_at', 'revoked_at', 'consumed_at', 'expires_at'], 'safe'],
            [['code'], 'string', 'max' => 20],
            [['token_hash'], 'string', 'length' => 64],
            [['code'], 'unique'],
            [['student_id'], 'exist', 'skipOnError' => true, 'targetClass' => Users::class, 'targetAttribute' => ['student_id' => 'id']],
            [['created_by'], 'exist', 'skipOnError' => true, 'targetClass' => Admins::class, 'targetAttribute' => ['created_by' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id'         => 'ID',
            'code'       => 'Код приглашения',
            'student_id' => 'Ученик',
            'created_by' => 'Создан админом',
            'used_by'    => 'Использован родителем',
            'used_at'    => 'Использован',
            'expires_at' => 'Действует до',
        ];
    }

    /**
     * Генерирует уникальный код приглашения (6 символов)
     */
    public static function generateCode(): string
    {
        do {
            $code = 'KIB-' . strtoupper(substr(base_convert(bin2hex(random_bytes(3)), 16, 36), 0, 4));
        } while (static::findOne(['code' => $code]));
        return $code;
    }

    public static function generateCanonicalCode(): string
    {
        do {
            $code = 'KIB-' . strtoupper(substr(base_convert(bin2hex(random_bytes(4)), 16, 36), 0, 6));
        } while (static::findOne(['token_hash' => self::hashCode($code)]));
        return $code;
    }

    public static function hashCode(string $code): string
    {
        return hash('sha256', trim($code));
    }

    public static function findByPlainCode(string $code): ?self
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        $invite = static::find()
            ->where(['token_hash' => self::hashCode($code)])
            ->one();

        if ($invite) {
            return $invite;
        }

        // Fallback by historical plaintext code with metric
        $legacyInvite = static::findOne(['code' => $code]);
        if ($legacyInvite) {
            Yii::warning([
                'event' => 'invite.legacy_fallback_used',
                'invite_id' => $legacyInvite->id,
            ], __METHOD__);
        }
        return $legacyInvite;
    }

    /**
     * Проверяет не истёк ли код
     */
    public function isExpired(): bool
    {
        return strtotime($this->expires_at) < time();
    }

    /**
     * @param bool $insert
     * @return bool
     */
    public function beforeSave($insert)
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }

        if ($this->code && !$this->token_hash) {
            $this->token_hash = self::hashCode((string)$this->code);
        }

        return true;
    }

    public function markConsumed(int $parentId): void
    {
        $now = date('Y-m-d H:i:s');
        $this->used_by = $parentId;
        $this->used_at = $now;
        if ($this->hasAttribute('consumed_at')) {
            $this->consumed_at = $now;
        }
    }

    public function fields()
    {
        $fields = parent::fields();
        unset($fields['code'], $fields['token_hash']);

        return $fields;
    }

    /**
     * Gets query for [[CreatedBy]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getCreatedBy()
    {
        return $this->hasOne(Admins::class, ['id' => 'created_by']);
    }

    /**
     * Gets query for [[Student]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getStudent()
    {
        return $this->hasOne(Users::class, ['id' => 'student_id']);
    }
}
