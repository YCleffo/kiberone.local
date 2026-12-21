<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property string $bucket_key
 * @property string $bucket_name
 * @property string $window_started_at
 * @property string $expires_at
 * @property int $hits
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 */
class RateLimitBucket extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'rate_limit_bucket';
    }

    public static function primaryKey(): array
    {
        return ['bucket_key'];
    }

    public function rules(): array
    {
        return [
            [['bucket_key', 'bucket_name', 'window_started_at', 'expires_at'], 'required'],
            [['window_started_at', 'expires_at', 'created_at', 'updated_at'], 'safe'],
            [['hits', 'version'], 'integer'],
            [['bucket_key'], 'string', 'length' => 64],
            [['bucket_name'], 'string', 'max' => 128],
            [['hits'], 'default', 'value' => 0],
            [['version'], 'default', 'value' => 1],
        ];
    }
}
