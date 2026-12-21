<?php

namespace app\models;

use app\models\Parents;
use yii\data\ActiveDataProvider;

/**
 * ParentsSearch represents the model behind the search form of `app\models\Parents`.
 */
class ParentsSearch extends Parents
{
    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['id'], 'integer'],
            [['first_name', 'last_name', 'email', 'phone', 'avatar', 'token', 'status', 'child_name_hint', 'created_at', 'updated_at'], 'safe'],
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
            Parents::find(),
            $params,
            [
            'id',
            'created_at',
            'updated_at',
        ],
            [
            'first_name',
            'last_name',
            'email',
            'phone',
            'avatar',
            'token',
            'child_name_hint',
        ],
            $formName
        );
    }
}
