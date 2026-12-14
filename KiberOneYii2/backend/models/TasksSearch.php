<?php

namespace app\models;

use app\models\Tasks;
use yii\data\ActiveDataProvider;

/**
 * TasksSearch represents the model behind the search form of `app\models\Tasks`.
 */
class TasksSearch extends Tasks
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'admin_id'], 'integer'],
            [['date', 'time', 'title', 'description', 'direction'], 'safe'],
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
            Tasks::find(),
            $params,
            [
            'id',
            'date',
            'time',
            'admin_id',
        ],
            [
            'title',
            'description',
            'direction',
        ],
            $formName
        );
    }
}
