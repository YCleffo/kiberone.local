<?php

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $student_id
 * @property string $token_hash
 * @property int|null $created_by
 * @property string $created_at
 * @property string $expires_at
 * @property string|null $used_at
 * @property string|null $revoked_at
 * @property string|null $used_ip
 * @property string|null $used_user_agent
 *
 * @property Users $student
 * @property Admins|null $createdByAdmin
 */
class StudentLoginLink extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'student_login_links';
    }

    public function rules(): array
    {
        return [
            [['student_id', 'token_hash', 'created_at', 'expires_at'], 'required'],
            [['student_id', 'created_by'], 'integer'],
            [['created_at', 'expires_at', 'used_at', 'revoked_at'], 'safe'],
            [['token_hash'], 'string', 'length' => 64],
            [['token_hash'], 'unique'],
            [['used_ip'], 'string', 'max' => 45],
            [['used_user_agent'], 'string', 'max' => 255],
            [['student_id'], 'exist', 'targetClass' => Users::class, 'targetAttribute' => ['student_id' => 'id']],
        ];
    }

    public function getStudent(): ActiveQuery
    {
        return $this->hasOne(Users::class, ['id' => 'student_id']);
    }

    public function getCreatedByAdmin(): ActiveQuery
    {
        return $this->hasOne(Admins::class, ['id' => 'created_by']);
    }
}
