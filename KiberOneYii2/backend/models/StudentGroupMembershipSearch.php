<?php

namespace app\models;

use yii\data\ActiveDataProvider;

/**
 * StudentGroupMembershipSearch represents the model behind the search form of `app\models\StudentGroupMembership`.
 */
class StudentGroupMembershipSearch extends StudentGroupMembership
{
    /** Свободный текст: имя/фамилия ученика, название группы, статус. */
    public ?string $q = null;

    public function rules(): array
    {
        return [
            [['id', 'student_id', 'group_id'], 'integer'],
            [['status', 'joined_at', 'left_at', 'created_at', 'updated_at'], 'safe'],
            [['q'], 'string', 'max' => 255],
        ];
    }

    public function scenarios(): array
    {
        return BaseSearchModel::searchScenarios($this);
    }

    public function search(array $params = [], ?string $formName = null): ActiveDataProvider
    {
        $query = StudentGroupMembership::find()->joinWith(['student', 'group']);
        $table = StudentGroupMembership::tableName();

        // id и status существуют и в присоединённых таблицах (users и т.п.):
        // без префикса таблицы MySQL даёт "Column is ambiguous".
        $dataProvider = BaseSearchModel::search(
            $this,
            $query,
            $params,
            [
                'student_id',
                'group_id',
            ],
            [
                'joined_at',
                'left_at',
            ],
            $formName
        );

        if ($this->id !== null && $this->id !== '') {
            $query->andWhere([$table . '.id' => $this->id]);
        }

        $status = trim((string)$this->status);
        if ($status !== '') {
            $query->andWhere([$table . '.status' => $status]);
        }

        $term = trim((string)$this->q);
        if ($term !== '') {
            $query->andWhere([
                'or',
                ['like', 'users.first_name', $term],
                ['like', 'users.last_name', $term],
                ['like', 'groups.name', $term],
                ['like', $table . '.status', $term],
            ]);
        }

        return $dataProvider;
    }
}
