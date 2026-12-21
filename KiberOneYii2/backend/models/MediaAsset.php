<?php

namespace app\models;

use app\models\query\MediaAssetQuery;
use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $owner_type
 * @property int $owner_id
 * @property string $purpose
 * @property string $storage_disk
 * @property string $storage_key
 * @property string|null $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $checksum_sha256
 * @property string $status
 * @property string|null $expires_at
 * @property string $created_at
 * @property string|null $attached_at
 * @property string|null $deleted_at
 */
class MediaAsset extends ActiveRecord
{
    public const SCENARIO_UPLOAD = 'upload';
    public const SCENARIO_ATTACH = 'attach';
    public const SCENARIO_STATUS = 'status';

    public const OWNER_STAFF = 'staff';
    public const OWNER_STUDENT = 'student';
    public const OWNER_PARENT = 'parent';
    public const OWNER_SYSTEM = 'system';

    public const PURPOSE_CHAT_MESSAGE = 'chat_message';
    public const PURPOSE_CHAT_ICON = 'chat_icon';
    public const PURPOSE_HOMEWORK = 'homework';
    public const PURPOSE_HOMEWORK_SUBMISSION = 'homework_submission';
    public const PURPOSE_PROFILE_AVATAR = 'profile_avatar';

    public const STATUS_PENDING = 'pending';
    public const STATUS_UPLOADED = 'uploaded';
    public const STATUS_ATTACHED = 'attached';
    public const STATUS_QUARANTINED = 'quarantined';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_DELETED = 'deleted';

    public static function tableName(): string
    {
        return 'media_asset';
    }

    /** @return MediaAssetQuery */
    public static function find()
    {
        return new MediaAssetQuery(static::class);
    }

    public function rules(): array
    {
        return [
            [['owner_type', 'owner_id', 'purpose', 'storage_disk', 'storage_key', 'mime_type', 'size_bytes', 'checksum_sha256'], 'required'],
            [['owner_id', 'size_bytes'], 'integer'],
            [['expires_at', 'created_at', 'attached_at', 'deleted_at'], 'safe'],
            [['owner_type'], 'in', 'range' => [self::OWNER_STAFF, self::OWNER_STUDENT, self::OWNER_PARENT, self::OWNER_SYSTEM]],
            [['purpose'], 'in', 'range' => [
                self::PURPOSE_CHAT_MESSAGE,
                self::PURPOSE_CHAT_ICON,
                self::PURPOSE_HOMEWORK,
                self::PURPOSE_HOMEWORK_SUBMISSION,
                self::PURPOSE_PROFILE_AVATAR,
            ]],
            [['status'], 'in', 'range' => [
                self::STATUS_PENDING,
                self::STATUS_UPLOADED,
                self::STATUS_ATTACHED,
                self::STATUS_QUARANTINED,
                self::STATUS_EXPIRED,
                self::STATUS_DELETED,
            ]],
            [['status'], 'default', 'value' => self::STATUS_PENDING],
            [['storage_disk'], 'string', 'max' => 32],
            [['storage_disk'], 'default', 'value' => 'private'],
            [['storage_key', 'original_name'], 'string', 'max' => 255],
            [['mime_type'], 'string', 'max' => 128],
            [['checksum_sha256'], 'string', 'length' => 64],
            [['storage_disk', 'storage_key'], 'unique', 'targetAttribute' => ['storage_disk', 'storage_key']],
        ];
    }

    public function scenarios(): array
    {
        $scenarios = parent::scenarios();
        $scenarios[self::SCENARIO_UPLOAD] = [
            'owner_type',
            'owner_id',
            'purpose',
            'storage_disk',
            'storage_key',
            'original_name',
            'mime_type',
            'size_bytes',
            'checksum_sha256',
            'status',
            'expires_at',
        ];
        $scenarios[self::SCENARIO_ATTACH] = ['status', 'attached_at'];
        $scenarios[self::SCENARIO_STATUS] = ['status', 'expires_at', 'deleted_at'];

        return $scenarios;
    }

    public function getMessageAttachments(): \yii\db\ActiveQuery
    {
        return $this->hasMany(MessageAttachment::class, ['media_asset_id' => 'id']);
    }

    public function getHomeworkMediaAttachments(): \yii\db\ActiveQuery
    {
        return $this->hasMany(HomeworkMediaAttachment::class, ['media_asset_id' => 'id']);
    }

    public function getHomeworkSubmissionAttachments(): \yii\db\ActiveQuery
    {
        return $this->hasMany(HomeworkSubmissionAttachment::class, ['media_asset_id' => 'id']);
    }

    public function getStaffOwner(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Admins::class, ['id' => 'owner_id']);
    }

    public function getStudentOwner(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Users::class, ['id' => 'owner_id']);
    }

    public function getParentOwner(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Parents::class, ['id' => 'owner_id']);
    }

    public function fields(): array
    {
        $fields = parent::fields();
        unset($fields['storage_key'], $fields['checksum_sha256']);

        return $fields;
    }
}
