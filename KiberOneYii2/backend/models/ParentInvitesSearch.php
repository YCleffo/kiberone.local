<?php

namespace app\models;

use app\models\ParentInvites;
use yii\data\ActiveDataProvider;

/**
 * ParentInvitesSearch represents the model behind the search form of `app\models\ParentInvites`.
 */
class ParentInvitesSearch extends ParentInvites
{
    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['id', 'student_id', 'created_by', 'used_by'], 'integer'],
            [['used_at', 'expires_at'], 'safe'],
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
            ParentInvites::find(),
            $params,
            [
            'id',
            'student_id',
            'created_by',
            'used_by',
            'used_at',
            'expires_at',
        ],
            [],
            $formName
        );
    }
}
