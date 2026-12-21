<?php

namespace app\models;

use backend\services\chat\ChatParticipantService;
use Yii;

/**
 * This is the model class for table "message_status".
 *
 * @property int $id
 * @property int $message_id
 * @property int $user_id
 * @property string|null $reader_type
 * @property int|null $reader_principal_id
 * @property int $is_read
 * @property string $read_at
 *
 * @property Message $message
 * @property Users $user
 */
class MessageStatus extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName(): string
    {
        return 'message_status';
    }

    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['message_id', 'user_id', 'read_at'], 'required'],
            [['message_id', 'user_id', 'reader_principal_id', 'is_read'], 'integer'],
            [['read_at'], 'safe'],
            [['reader_type'], 'string', 'max' => 24],
            [['user_id'], 'exist', 'skipOnError' => true, 'targetClass' => Users::class, 'targetAttribute' => ['user_id' => 'id']],
            [['message_id'], 'exist', 'skipOnError' => true, 'targetClass' => Message::class, 'targetAttribute' => ['message_id' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels(): array
    {
        return [
            'id' => 'ID',
            'message_id' => 'ID сообщения',
            'user_id' => 'ID ученика',
            'is_read' => 'Прочитано',
            'read_at' => 'Время прочтения',
        ];
    }

    /**
     * Gets query for [[Message]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getMessage()
    {
        return $this->hasOne(Message::class, ['id' => 'message_id']);
    }

    /**
     * Gets query for [[User]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getUser()
    {
        return $this->hasOne(Users::class, ['id' => 'user_id']);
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

        if ($this->user_id !== null && ($this->reader_type === null || $this->reader_principal_id === null)) {
            $principal = (new ChatParticipantService())->principalFromLegacyChatUserId((int)$this->user_id);
            $this->reader_type = $principal['type'];
            $this->reader_principal_id = $principal['id'];
        }

        return true;
    }
}
