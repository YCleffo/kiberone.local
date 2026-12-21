<?php

namespace app\models;

use app\models\query\MediaAttachmentQuery;
use yii\db\ActiveRecord;

/**
 * @property int $homework_id
 * @property int $media_asset_id
 * @property int $sort_order
 * @property string $created_at
 *
 * @property Homework $homework
 * @property MediaAsset $mediaAsset
 */
class HomeworkMediaAttachment extends ActiveRecord
{
    public const SCENARIO_ATTACH = 'attach';
    public const SCENARIO_SORT = 'sort';

    public static function tableName(): string
    {
        return 'homework_media_attachment';
    }

    public static function primaryKey(): array
    {
        return ['homework_id', 'media_asset_id'];
    }

    /** @return MediaAttachmentQuery<static> */
    public static function find()
    {
        return new MediaAttachmentQuery(static::class);
    }

    public function rules(): array
    {
        return [
            [['homework_id', 'media_asset_id'], 'required'],
            [['homework_id', 'media_asset_id', 'sort_order'], 'integer'],
            [['created_at'], 'safe'],
            [['sort_order'], 'default', 'value' => 0],
            [['homework_id'], 'exist', 'skipOnError' => true, 'targetClass' => Homework::class, 'targetAttribute' => ['homework_id' => 'id']],
            [['media_asset_id'], 'exist', 'skipOnError' => true, 'targetClass' => MediaAsset::class, 'targetAttribute' => ['media_asset_id' => 'id']],
        ];
    }

    public function scenarios(): array
    {
        $scenarios = parent::scenarios();
        $scenarios[self::SCENARIO_ATTACH] = ['homework_id', 'media_asset_id', 'sort_order', 'created_at'];
        $scenarios[self::SCENARIO_SORT] = ['sort_order'];

        return $scenarios;
    }

    public function getHomework(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Homework::class, ['id' => 'homework_id']);
    }

    public function getMediaAsset(): \yii\db\ActiveQuery
    {
        return $this->hasOne(MediaAsset::class, ['id' => 'media_asset_id']);
    }
}
