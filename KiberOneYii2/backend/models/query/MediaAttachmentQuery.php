<?php

namespace app\models\query;

use app\models\MediaAsset;
use yii\db\ActiveQuery;
use yii\db\Expression;

/**
 * @template TAttachment of \yii\db\ActiveRecord
 * @extends ActiveQuery<TAttachment>
 */
class MediaAttachmentQuery extends ActiveQuery
{
    /**
     * @param class-string<TAttachment> $modelClass
     * @param array<string, mixed> $config
     */
    public function __construct($modelClass, $config = [])
    {
        parent::__construct($modelClass, $config);
    }

    public function active(): self
    {
        $table = MediaAsset::tableName();

        return $this
            ->joinWith('mediaAsset')
            ->andWhere(['not in', $table . '.status', [MediaAsset::STATUS_EXPIRED, MediaAsset::STATUS_DELETED]])
            ->andWhere([
                'or',
                [$table . '.expires_at' => null],
                ['>', $table . '.expires_at', new Expression('CURRENT_TIMESTAMP(6)')],
            ]);
    }

    public function pending(): self
    {
        return $this
            ->joinWith('mediaAsset')
            ->andWhere([MediaAsset::tableName() . '.status' => MediaAsset::STATUS_PENDING]);
    }

    public function expired(): self
    {
        $table = MediaAsset::tableName();

        return $this
            ->joinWith('mediaAsset')
            ->andWhere([
                'or',
                [$table . '.status' => MediaAsset::STATUS_EXPIRED],
                ['<=', $table . '.expires_at', new Expression('CURRENT_TIMESTAMP(6)')],
            ]);
    }

    public function deleted(): self
    {
        return $this
            ->joinWith('mediaAsset')
            ->andWhere([MediaAsset::tableName() . '.status' => MediaAsset::STATUS_DELETED]);
    }
}
