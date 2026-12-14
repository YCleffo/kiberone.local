<?php

namespace app\models\query;

use yii\db\ActiveQuery;
use yii\db\Expression;
use app\models\AuthEmailChallenge;

/** @extends ActiveQuery<AuthEmailChallenge> */
class AuthEmailChallengeQuery extends ActiveQuery
{
    public function active(): self
    {
        return $this
            ->andWhere(['consumed_at' => null])
            ->andWhere(['>', 'expires_at', new Expression('CURRENT_TIMESTAMP(6)')]);
    }

    public function pending(): self
    {
        return $this->active();
    }

    public function expired(): self
    {
        return $this
            ->andWhere(['consumed_at' => null])
            ->andWhere(['<=', 'expires_at', new Expression('CURRENT_TIMESTAMP(6)')]);
    }

    public function deleted(): self
    {
        return $this->consumed();
    }

    public function consumed(): self
    {
        return $this->andWhere(['not', ['consumed_at' => null]]);
    }
}
