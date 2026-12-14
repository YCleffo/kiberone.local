<?php

namespace app\models;

use app\models\MessageStatus;
use yii\data\ActiveDataProvider;

/**
 * MessageStatusSearch represents the model behind the search form of `app\models\MessageStatus`.
 */
class MessageStatusSearch extends MessageStatus
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'message_id', 'user_id', 'reader_id', 'reader_principal_id', 'is_read'], 'integer'],
            [['reader_type', 'read_at'], 'safe'],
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
            MessageStatus::find(),
            $params,
            [
            'id',
            'message_id',
            'user_id',
            'reader_id',
            'reader_principal_id',
            'is_read',
            'read_at',
        ],
            [
            'reader_type',
        ],
            $formName
        );
    }
}
