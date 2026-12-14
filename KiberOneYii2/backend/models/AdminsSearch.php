<?php

namespace app\models;

use app\models\Admins;
use yii\data\ActiveDataProvider;

/**
 * AdminsSearch represents the model behind the search form of `app\models\Admins`.
 */
class AdminsSearch extends Admins
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'groups_id', 'online'], 'integer'],
            [['email', 'email_normalized', 'first_name', 'last_name', 'password', 'birthdate', 'role', 'last_visit', 'settings', 'settings_backend', 'avatar'], 'safe'],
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
            Admins::find(),
            $params,
            [
                'id',
                'birthdate',
                'groups_id',
                'last_visit',
                'online',
            ],
            [
                'email',
                'email_normalized',
                'first_name',
                'last_name',
                'password',
                'role',
                'settings',
                'settings_backend',
                'avatar',
            ],
            $formName
        );
    }
}
