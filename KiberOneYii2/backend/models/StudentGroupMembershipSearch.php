<?php

namespace app\models;

use yii\data\ActiveDataProvider;

/**
 * StudentGroupMembershipSearch represents the model behind the search form of `app\models\StudentGroupMembership`.
 */
class StudentGroupMembershipSearch extends StudentGroupMembership
{
    public function rules(): array
    {
        return [
            [['id', 'student_id', 'group_id'], 'integer'],
            [['status', 'joined_at', 'left_at', 'created_at', 'updated_at'], 'safe'],
        ];
    }

    public function scenarios(): array
    {
        return BaseSearchModel::searchScenarios($this);
    }

    public function search(array $params = [], ?string $formName = null): ActiveDataProvider
    {
        return BaseSearchModel::search(
            $this,
            StudentGroupMembership::find(),
            $params,
            [
                'id',
                'student_id',
                'group_id',
                'status',
            ],
            [
                'joined_at',
                'left_at',
            ],
            $formName
        );
    }
}
