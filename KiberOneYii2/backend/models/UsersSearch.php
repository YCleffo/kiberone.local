<?php

namespace app\models;

use yii\data\ActiveDataProvider;

/**
 * UsersSearch represents the model behind the search form of `app\models\Users`.
 */
class UsersSearch extends Users
{
    public ?int $groupId = null;

    public function rules(): array
    {
        return [
            [['id', 'groupId'], 'integer'],
            [['first_name', 'last_name', 'birthdate', 'email', 'email_normalized', 'password', 'status', 'contract', 'full_name_of_parents', 'phone_number'], 'safe'],
        ];
    }

    public function scenarios(): array
    {
        return BaseSearchModel::searchScenarios($this);
    }

    public function search(array $params = [], ?string $formName = null): ActiveDataProvider
    {
        $query = Users::find();
        if (!empty($params['groupId']) || !empty($this->groupId)) {
            $gid = (int)($params['groupId'] ?? $this->groupId);
            $query->innerJoin('student_group_memberships sgm', 'sgm.student_id = users.id')
                ->andWhere(['sgm.group_id' => $gid, 'sgm.status' => StudentGroupMembership::STATUS_ACTIVE, 'sgm.left_at' => null]);
        }

        return BaseSearchModel::search(
            $this,
            $query,
            $params,
            [
                'id',
                'birthdate',
            ],
            [
                'first_name',
                'last_name',
                'email',
                'email_normalized',
                'password',
                'status',
                'contract',
                'full_name_of_parents',
                'phone_number',
            ],
            $formName
        );
    }
}
