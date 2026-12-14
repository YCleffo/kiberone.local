<?php

namespace app\models;

use yii\data\ActiveDataProvider;

/**
 * LessonsSearch represents the model behind the search form of `app\models\Lesson`.
 */
class LessonsSearch extends Lesson
{
    public function rules(): array
    {
        return [
            [['id', 'group_module_id', 'lesson_number', 'tutor_id'], 'integer'],
            [['starts_at', 'ends_at', 'status', 'created_at', 'updated_at'], 'safe'],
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
            Lesson::find(),
            $params,
            [
                'id',
                'group_module_id',
                'lesson_number',
                'tutor_id',
                'status',
            ],
            [
                'starts_at',
                'ends_at',
            ],
            $formName
        );
    }
}
