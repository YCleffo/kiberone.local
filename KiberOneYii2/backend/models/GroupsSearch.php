<?php

namespace app\models;

use app\models\Groups;
use yii\data\ActiveDataProvider;

/**
 * GroupsSearch represents the model behind the search form of `app\models\Groups`.
 */
class GroupsSearch extends Groups
{
    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['id'], 'integer'],
            [['name', 'day', 'time'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function scenarios()
    {
        return BaseSearchModel::searchScenarios($this);
    }

    /**
     * Creates data provider instance with search query applied
     *
     * @param array $params
     * @param string|null $formName Form name to be used into `->load()` method.
     *
     * @return ActiveDataProvider
     */
    public function search($params, $formName = null)
    {
        return BaseSearchModel::search(
            $this,
            Groups::find(),
            $params,
            [
            'id',
        ],
            [
            'name',
            'day',
            'time',
        ],
            $formName
        );
    }
}
