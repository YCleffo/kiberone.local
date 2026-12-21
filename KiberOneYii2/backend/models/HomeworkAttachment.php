<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $purpose
 * @property int $homework_id
 * @property int|null $submission_id
 * @property string $uploader_type
 * @property int $uploader_id
 * @property string $storage_disk
 * @property string $storage_path
 * @property string|null $original_name
 * @property string $mime
 * @property int $size_bytes
 * @property string $checksum_sha256
 * @property string $status
 * @property string|null $attached_at
 * @property string|null $expires_at
 * @property string|null $deleted_at
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Homework $homework
 * @property HomeworkSubmission|null $submission
 */
class HomeworkAttachment extends ActiveRecord
{
    public const PURPOSE_HOMEWORK = 'homework';
    public const PURPOSE_SUBMISSION = 'submission';

    public const STATUS_UPLOADED = 'uploaded';
    public const STATUS_ATTACHED = 'attached';
    public const STATUS_QUARANTINED = 'quarantined';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_DELETED = 'deleted';

    public static function tableName(): string
    {
        return 'homework_attachment';
    }

    public function rules(): array
    {
        return [
            [['purpose', 'homework_id', 'uploader_type', 'uploader_id', 'storage_path', 'mime', 'size_bytes', 'checksum_sha256'], 'required'],
            [['homework_id', 'submission_id', 'uploader_id', 'size_bytes'], 'integer'],
            [['attached_at', 'expires_at', 'deleted_at', 'created_at', 'updated_at'], 'safe'],
            [['purpose'], 'in', 'range' => [self::PURPOSE_HOMEWORK, self::PURPOSE_SUBMISSION]],
            [['status'], 'in', 'range' => [self::STATUS_UPLOADED, self::STATUS_ATTACHED, self::STATUS_QUARANTINED, self::STATUS_EXPIRED, self::STATUS_DELETED]],
            [['status'], 'default', 'value' => self::STATUS_UPLOADED],
            [['uploader_type'], 'string', 'max' => 24],
            [['storage_disk'], 'string', 'max' => 64],
            [['storage_disk'], 'default', 'value' => 'private'],
            [['storage_path'], 'string', 'max' => 1024],
            [['original_name'], 'string', 'max' => 255],
            [['mime'], 'string', 'max' => 128],
            [['checksum_sha256'], 'string', 'length' => 64],
            [['homework_id'], 'exist', 'skipOnError' => true, 'targetClass' => Homework::class, 'targetAttribute' => ['homework_id' => 'id']],
            [['submission_id'], 'exist', 'skipOnError' => true, 'targetClass' => HomeworkSubmission::class, 'targetAttribute' => ['submission_id' => 'id']],
        ];
    }

    public function getHomework(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Homework::class, ['id' => 'homework_id']);
    }

    public function getSubmission(): \yii\db\ActiveQuery
    {
        return $this->hasOne(HomeworkSubmission::class, ['id' => 'submission_id']);
    }

    public function fields(): array
    {
        $fields = parent::fields();
        unset($fields['storage_path'], $fields['checksum_sha256']);

        return $fields;
    }
}
