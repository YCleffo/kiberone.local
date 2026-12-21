<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $chat_id
 * @property string $participant_type
 * @property int $participant_id
 * @property string $role
 * @property string|null $added_by_type
 * @property int|null $added_by_id
 * @property string $joined_at
 * @property string|null $left_at
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Chat $chat
 */
class ChatParticipant extends ActiveRecord
{
    public const TYPE_STUDENT = 'student';
    public const TYPE_STAFF = 'staff';
    public const TYPE_PARENT = 'parent';

    public const ROLE_OWNER = 'owner';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_MODERATOR = 'moderator';
    public const ROLE_MEMBER = 'member';

    public static function tableName(): string
    {
        return 'chat_participant';
    }

    public function rules(): array
    {
        return [
            [['chat_id', 'participant_type', 'participant_id'], 'required'],
            [['chat_id', 'participant_id', 'added_by_id'], 'integer'],
            [['joined_at', 'left_at', 'created_at', 'updated_at'], 'safe'],
            [['participant_type', 'added_by_type'], 'in', 'range' => [self::TYPE_STUDENT, self::TYPE_STAFF, self::TYPE_PARENT]],
            [['role'], 'in', 'range' => [self::ROLE_OWNER, self::ROLE_ADMIN, self::ROLE_MODERATOR, self::ROLE_MEMBER]],
            [['role'], 'default', 'value' => self::ROLE_MEMBER],
            [['chat_id', 'participant_type', 'participant_id'], 'unique', 'targetAttribute' => ['chat_id', 'participant_type', 'participant_id']],
            [['chat_id'], 'exist', 'skipOnError' => true, 'targetClass' => Chat::class, 'targetAttribute' => ['chat_id' => 'id']],
        ];
    }

    public function getChat(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Chat::class, ['id' => 'chat_id']);
    }

    public static function typeForChatUserId(int $chat_user_id): string
    {
        return $chat_user_id >= 1000000000 ? self::TYPE_STAFF : self::TYPE_STUDENT;
    }

    public static function principalIdForChatUserId(int $chat_user_id): int
    {
        return $chat_user_id >= 1000000000 ? $chat_user_id - 1000000000 : $chat_user_id;
    }
}
