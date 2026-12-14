<?php

namespace app\models;

use app\models\AuditEvent;
use yii\data\ActiveDataProvider;

/**
 * AuditEventSearch represents the model behind the search form of `app\models\AuditEvent`.
 */
class AuditEventSearch extends AuditEvent
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'actor_id', 'session_id'], 'integer'],
            [['request_id', 'occurred_at', 'channel', 'actor_type', 'subject_type', 'subject_id', 'action', 'result', 'http_method', 'route', 'ip_hash', 'user_agent_hash', 'changes_json', 'metadata_json', 'created_at'], 'safe'],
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
            AuditEvent::find(),
            $params,
            [
            'id',
            'occurred_at',
            'actor_id',
            'session_id',
            'created_at',
        ],
            [
            'request_id',
            'channel',
            'actor_type',
            'subject_type',
            'subject_id',
            'action',
            'result',
            'http_method',
            'route',
            'ip_hash',
            'user_agent_hash',
            'changes_json',
            'metadata_json',
        ],
            $formName
        );
    }
}
