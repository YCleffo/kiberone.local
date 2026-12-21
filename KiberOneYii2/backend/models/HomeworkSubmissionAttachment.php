<?php

namespace app\models;

use app\models\query\MediaAttachmentQuery;
use yii\db\ActiveRecord;

/**
 * @property int $submission_id
 * @property int $media_asset_id
 * @property int $sort_order
 * @property string $created_at
 *
 * @property HomeworkSubmission $submission
 * @property MediaAsset $mediaAsset
 */
class HomeworkSubmissionAttachment extends ActiveRecord
{
    public const SCENARIO_ATTACH = 'attach';
    public const SCENARIO_SORT = 'sort';

    public static function tableName(): string
    {
        return 'homework_submission_attachment';
    }

    public static function primaryKey(): array
    {
        return ['submission_id', 'media_asset_id'];
    }

    /** @return MediaAttachmentQuery<static> */
    public static function find()
    {
        return new MediaAttachmentQuery(static::class);
    }

    public function rules(): array
    {
        return [
            [['submission_id', 'media_asset_id'], 'required'],
            [['submission_id', 'media_asset_id', 'sort_order'], 'integer'],
            [['created_at'], 'safe'],
            [['sort_order'], 'default', 'value' => 0],
            [['submission_id'], 'exist', 'skipOnError' => true, 'targetClass' => HomeworkSubmission::class, 'targetAttribute' => ['submission_id' => 'id']],
            [['media_asset_id'], 'exist', 'skipOnError' => true, 'targetClass' => MediaAsset::class, 'targetAttribute' => ['media_asset_id' => 'id']],
        ];
    }

    public function scenarios(): array
    {
        $scenarios = parent::scenarios();
        $scenarios[self::SCENARIO_ATTACH] = ['submission_id', 'media_asset_id', 'sort_order', 'created_at'];
        $scenarios[self::SCENARIO_SORT] = ['sort_order'];

        return $scenarios;
    }

    public function getSubmission(): \yii\db\ActiveQuery
    {
        return $this->hasOne(HomeworkSubmission::class, ['id' => 'submission_id']);
    }

    public function getMediaAsset(): \yii\db\ActiveQuery
    {
        return $this->hasOne(MediaAsset::class, ['id' => 'media_asset_id']);
    }
}
