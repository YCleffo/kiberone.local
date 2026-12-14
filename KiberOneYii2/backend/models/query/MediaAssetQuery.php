<?php

namespace app\models\query;

use app\models\MediaAsset;
use yii\db\ActiveQuery;
use yii\db\Expression;

/** @extends ActiveQuery<MediaAsset> */
class MediaAssetQuery extends ActiveQuery
{
    public function active(): self
    {
        $table = MediaAsset::tableName();

        return $this
            ->andWhere(['not in', $table . '.status', [MediaAsset::STATUS_EXPIRED, MediaAsset::STATUS_DELETED]])
            ->andWhere([
                'or',
                [$table . '.expires_at' => null],
                ['>', $table . '.expires_at', new Expression('CURRENT_TIMESTAMP(6)')],
            ]);
    }

    public function pending(): self
    {
        return $this->andWhere([MediaAsset::tableName() . '.status' => MediaAsset::STATUS_PENDING]);
    }

    public function uploaded(): self
    {
        return $this->andWhere([MediaAsset::tableName() . '.status' => MediaAsset::STATUS_UPLOADED]);
    }

    public function attached(): self
    {
        return $this->andWhere([MediaAsset::tableName() . '.status' => MediaAsset::STATUS_ATTACHED]);
    }

    public function expired(): self
    {
        $table = MediaAsset::tableName();

        return $this->andWhere([
            'or',
            [$table . '.status' => MediaAsset::STATUS_EXPIRED],
            ['<=', $table . '.expires_at', new Expression('CURRENT_TIMESTAMP(6)')],
        ]);
    }

    public function deleted(): self
    {
        return $this->andWhere([MediaAsset::tableName() . '.status' => MediaAsset::STATUS_DELETED]);
    }
}
