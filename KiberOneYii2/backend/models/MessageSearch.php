<?php

namespace app\models;

use app\models\Message;
use yii\data\ActiveDataProvider;

/**
 * MessageSearch represents the model behind the search form of `app\models\Message`.
 */
class MessageSearch extends Message
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'chat_id', 'sender_id', 'sender_principal_id', 'deleted_by_id'], 'integer'],
            [['sender_type', 'encrypted_text', 'type', 'media_url', 'created_at', 'deleted_at', 'deleted_by_type'], 'safe'],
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
            Message::find(),
            $params,
            [
            'id',
            'chat_id',
            'sender_id',
            'sender_principal_id',
            'created_at',
            'deleted_at',
            'deleted_by_id',
        ],
            [
            'sender_type',
            'encrypted_text',
            'type',
            'media_url',
            'deleted_by_type',
        ],
            $formName
        );
    }
}
