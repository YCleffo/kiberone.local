<?php

namespace app\models;

use app\models\AdminGroup;
use yii\data\ActiveDataProvider;

/**
 * AdminGroupSearch represents the model behind the search form of `app\models\AdminGroup`.
 */
class AdminGroupSearch extends AdminGroup
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['admin_id', 'group_id'], 'integer'],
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
            AdminGroup::find(),
            $params,
            [
            'admin_id',
            'group_id',
        ],
            [],
            $formName
        );
    }
}
