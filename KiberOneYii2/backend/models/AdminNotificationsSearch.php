<?php

namespace app\models;

use app\models\AdminNotifications;
use yii\data\ActiveDataProvider;

/**
 * AdminNotificationsSearch represents the model behind the search form of `app\models\AdminNotifications`.
 */
class AdminNotificationsSearch extends AdminNotifications
{
    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['id', 'is_read', 'recipient_id'], 'integer'],
            [['type', 'payload', 'recipient_type', 'created_at', 'read_at'], 'safe'],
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
            AdminNotifications::find(),
            $params,
            [
            'id',
            'is_read',
            'recipient_id',
            'created_at',
            'read_at',
        ],
            [
            'type',
            'payload',
            'recipient_type',
        ],
            $formName
        );
    }
}
