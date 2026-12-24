<?php

namespace app\models;

use backend\services\chat\ChatParticipantService;
use backend\services\chat\ChatKeyEnvelopeService;
use RuntimeException;
use Yii;

/**
 * This is the model class for table "chat".
 *
 * @property int $id
 * @property int|null $created_by
 * @property string|null $created_by_type
 * @property int|null $created_by_id
 * @property int $is_group
 * @property string|null $title
 * @property string|null $icon
 * @property string $encryption_key
 * @property string|null $encryption_key_ciphertext
 * @property string|null $encryption_key_kid
 * @property int|null $crypto_version
 * @property string $created_at
 * @property string $updated_at
 * @property bool $isNewRecord
 *
 * @property ChatParticipant[] $participants
 * @property Message[] $messages
 */
class Chat extends \yii\db\ActiveRecord
{
    public const LEGACY_KEY_WRAPPED_MARKER = '__wrapped_in_envelope__';

    private bool $encryptionKeyEnvelopePrepared = false;

    public static function tableName(): string
    {
        return 'chat';
    }

    public function rules(): array
    {
        return [
            [['created_by', 'created_by_id', 'is_group', 'crypto_version'], 'integer'],
            [['updated_at'], 'required'],
            [['created_at', 'updated_at'], 'safe'],
            [['title'], 'string', 'max' => 255],
            [['icon'], 'string'],
            [['created_by_type'], 'string', 'max' => 24],
            [['encryption_key', 'encryption_key_ciphertext'], 'string', 'max' => 512],
            [['encryption_key_kid'], 'string', 'max' => 64],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'created_by' => 'Автор',
            'created_by_type' => 'Тип создателя',
            'created_by_id' => 'ИД создателя',
            'is_group' => 'Групповой чат',
            'title' => 'Заголовок',
            'icon' => 'Иконка',
            'encryption_key' => 'Ключ шифрования',
            'encryption_key_ciphertext' => 'Зашифрованный ключ шифрования',
            'encryption_key_kid' => 'ИД ключа шифрования',
            'crypto_version' => 'Версия шифрования',
            'created_at' => 'Создано',
            'updated_at' => 'Обновлено',
        ];
    }

    public function getParticipants(): \yii\db\ActiveQuery
    {
        return $this->hasMany(ChatParticipant::class, ['chat_id' => 'id']);
    }

    public function getMessages(): \yii\db\ActiveQuery
    {
        return $this->hasMany(Message::class, ['chat_id' => 'id']);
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

        if ($this->created_by !== null && ($this->created_by_type === null || $this->created_by_id === null)) {
            $principal = (new ChatParticipantService())->principalFromLegacyChatUserId((int)$this->created_by);
            $this->created_by_type = $principal['type'];
            $this->created_by_id = $principal['id'];
        }

        return $this->prepareEncryptionKeyEnvelope();
    }

    /**
     * @return bool
     */
    public function beforeValidate()
    {
        if (!parent::beforeValidate()) {
            return false;
        }

        return $this->prepareEncryptionKeyEnvelope();
    }

    public function setPlainEncryptionKeyForStorage(?string $plainKey): bool
    {
        $plainKey = trim((string)$plainKey);
        if ($plainKey === '') {
            $this->addError('encryption_key', 'Chat encryption key is required.');
            return false;
        }

        try {
            $envelope = (new ChatKeyEnvelopeService())->wrap($plainKey);
        } catch (RuntimeException $exception) {
            Yii::error('Chat key envelope wrapping failed: ' . $exception->getMessage(), __METHOD__);
            $this->addError('encryption_key', 'Chat key encryption is not configured.');
            return false;
        }

        $this->encryption_key = self::LEGACY_KEY_WRAPPED_MARKER;
        $this->encryption_key_ciphertext = $envelope['ciphertext'];
        $this->encryption_key_kid = $envelope['kid'];
        $this->crypto_version = $envelope['crypto_version'];
        $this->encryptionKeyEnvelopePrepared = true;

        return true;
    }

    public function fields(): array
    {
        $fields = parent::fields();
        unset($fields['encryption_key'], $fields['encryption_key_ciphertext'], $fields['encryption_key_kid']);

        return $fields;
    }

    private function prepareEncryptionKeyEnvelope(): bool
    {
        if ($this->encryptionKeyEnvelopePrepared) {
            return true;
        }

        $ciphertext = trim((string)$this->encryption_key_ciphertext);
        $legacyValue = trim((string)$this->encryption_key);

        if ($ciphertext !== '') {
            $this->encryption_key = self::LEGACY_KEY_WRAPPED_MARKER;
            if ($this->crypto_version === null) {
                $this->crypto_version = ChatKeyEnvelopeService::CRYPTO_VERSION;
            }
            $this->encryptionKeyEnvelopePrepared = true;
            return true;
        }

        if ($legacyValue !== '' && $legacyValue !== self::LEGACY_KEY_WRAPPED_MARKER) {
            if (!$this->isNewRecord && !$this->isAttributeChanged('encryption_key')) {
                return true;
            }

            return $this->setPlainEncryptionKeyForStorage($legacyValue);
        }

        if ($this->isNewRecord) {
            $this->addError('encryption_key', 'Chat encryption key envelope is required.');
            return false;
        }

        return true;
    }

}
