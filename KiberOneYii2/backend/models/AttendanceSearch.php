<?php

namespace app\models;

use yii\data\ActiveDataProvider;

/**
 * AttendanceSearch represents the model behind the search form of `app\models\Attendance`.
 */
class AttendanceSearch extends Attendance
{
    public function rules(): array
    {
        return [
            [['id', 'lesson_id', 'student_id', 'additional_cyberon', 'penalty', 'penalty_count', 'cyberon', 'restorative', 'created_by_staff_id', 'updated_by_staff_id'], 'integer'],
            [['status', 'comment', 'created_at', 'updated_at'], 'safe'],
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
            Attendance::find(),
            $params,
            [
                'id',
                'lesson_id',
                'student_id',
                'status',
                'additional_cyberon',
                'penalty',
                'penalty_count',
                'cyberon',
                'restorative',
                'created_by_staff_id',
                'updated_by_staff_id',
            ],
            [
                'comment',
            ],
            $formName
        );
    }
}
