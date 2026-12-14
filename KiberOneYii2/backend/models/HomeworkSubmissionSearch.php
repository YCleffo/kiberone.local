<?php

namespace app\models;

use yii\data\ActiveDataProvider;

/**
 * HomeworkSubmissionSearch represents the model behind the search form of `app\models\HomeworkSubmission`.
 */
class HomeworkSubmissionSearch extends HomeworkSubmission
{
    public function rules(): array
    {
        return [
            [['id', 'homework_assignment_id'], 'integer'],
            [['content', 'status', 'tutor_comment', 'submitted_at', 'checked_at'], 'safe'],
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
            HomeworkSubmission::find(),
            $params,
            [
                'id',
                'homework_assignment_id',
                'status',
                'submitted_at',
                'checked_at',
            ],
            [
                'content',
                'tutor_comment',
            ],
            $formName
        );
    }
}
