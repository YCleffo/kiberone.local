<?php

namespace app\models;

use app\models\Chat;
use yii\data\ActiveDataProvider;

/**
 * ChatSearch represents the model behind the search form of `app\models\Chat`.
 */
class ChatSearch extends Chat
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'created_by', 'created_by_id', 'is_group', 'crypto_version'], 'integer'],
            [['created_by_type', 'title', 'icon', 'encryption_key', 'encryption_key_ciphertext', 'encryption_key_kid', 'created_at', 'updated_at', 'deleted_at'], 'safe'],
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
            Chat::find(),
            $params,
            [
            'id',
            'created_by',
            'created_by_id',
            'is_group',
            'crypto_version',
            'created_at',
            'updated_at',
            'deleted_at',
        ],
            [
            'created_by_type',
            'title',
            'icon',
            'encryption_key',
            'encryption_key_ciphertext',
            'encryption_key_kid',
        ],
            $formName
        );
    }
}
