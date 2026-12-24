<?php

namespace app\models;

use backend\services\chat\ChatParticipantService;

/**
 * This is the model class for table "message".
 *
 * @property int $id
 * @property int $chat_id
 * @property int $sender_id
 * @property string|null $sender_type
 * @property int|null $sender_principal_id
 * @property string|null $client_message_id
 * @property string|null $client_request_hash
 * @property string $encrypted_text
 * @property string $type
 * @property string|null $media_url
 * @property string $created_at
 *
 * @property Chat $chat
 * @property MessageAttachment[] $messageAttachments
 * @property MessageStatus[] $messageStatuses
 * @property Users $sender
 */
class Message extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName(): string
    {
        return 'message';
    }

    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['chat_id', 'sender_id', 'encrypted_text', 'type'], 'required'],
            [['chat_id', 'sender_id', 'sender_principal_id'], 'integer'],
            [['encrypted_text'], 'string'],
            [['client_message_id'], 'string', 'max' => 64],
            [['client_request_hash'], 'string', 'length' => 64],
            [['created_at'], 'safe'],
            [['sender_type'], 'string', 'max' => 24],
            [['type'], 'string', 'max' => 32],
            [['media_url'], 'string', 'max' => 255],
            [['chat_id'], 'exist', 'skipOnError' => true, 'targetClass' => Chat::class, 'targetAttribute' => ['chat_id' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'chat_id' => 'ИД чата',
            'sender_id' => 'ИД отправителя',
            'encrypted_text' => 'Зашифрованный текст',
            'type' => 'Тип',
            'media_url' => 'Ссылка на медиа',
            'created_at' => 'Создано',
        ];
    }

    /**
     * Gets query for [[Chat]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getChat()
    {
        return $this->hasOne(Chat::class, ['id' => 'chat_id']);
    }

    /**
     * Gets query for [[MessageStatuses]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getMessageStatuses()
    {
        return $this->hasMany(MessageStatus::class, ['message_id' => 'id']);
    }

    public function getMessageAttachments(): \yii\db\ActiveQuery
    {
        return $this->hasMany(MessageAttachment::class, ['message_id' => 'id'])
            ->orderBy(['sort_order' => SORT_ASC, 'media_asset_id' => SORT_ASC]);
    }

    /**
     * Gets query for [[Sender]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getSender()
    {
        return $this->hasOne(Users::class, ['id' => 'sender_id']);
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

        if ($this->sender_id !== null && ($this->sender_type === null || $this->sender_principal_id === null)) {
            $principal = (new ChatParticipantService())->principalFromLegacyChatUserId((int)$this->sender_id);
            $this->sender_type = $principal['type'];
            $this->sender_principal_id = $principal['id'];
        }

        return true;
    }
}
