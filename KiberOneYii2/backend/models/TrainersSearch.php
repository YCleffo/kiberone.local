<?php

namespace app\models;

use app\models\Trainers;
use yii\data\ActiveDataProvider;

/**
 * TrainersSearch represents the model behind the search form of `app\models\Trainers`.
 */
class TrainersSearch extends Trainers
{
    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['id', 'is_active'], 'integer'],
            [['name', 'value', 'url', 'created_at', 'updated_at'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function scenarios(): array
    {
        return BaseSearchModel::searchScenarios($this);
    }

    /**
     * Creates data provider instance with search query applied
     *
     * @param array $params
     *
     * @return ActiveDataProvider
     * @param string|null $formName
     */
    public function search($params, $formName = null)
    {
        return BaseSearchModel::search(
            $this,
            Trainers::find(),
            $params,
            [
            'id',
            'is_active',
            'created_at',
            'updated_at',
        ],
            [
            'name',
            'value',
            'url',
        ],
            $formName
        );
    }
}
