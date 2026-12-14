<?php

namespace app\models;

use app\models\SecurityEvent;
use yii\data\ActiveDataProvider;

/**
 * SecurityEventSearch represents the model behind the search form of `app\models\SecurityEvent`.
 */
class SecurityEventSearch extends SecurityEvent
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'actor_id'], 'integer'],
            [['request_id', 'occurred_at', 'event_type', 'result', 'actor_type', 'identifier_hash', 'ip_hash', 'user_agent_hash', 'route', 'metadata_json', 'created_at'], 'safe'],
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
            SecurityEvent::find(),
            $params,
            [
            'id',
            'occurred_at',
            'actor_id',
            'created_at',
        ],
            [
            'request_id',
            'event_type',
            'result',
            'actor_type',
            'identifier_hash',
            'ip_hash',
            'user_agent_hash',
            'route',
            'metadata_json',
        ],
            $formName
        );
    }
}
