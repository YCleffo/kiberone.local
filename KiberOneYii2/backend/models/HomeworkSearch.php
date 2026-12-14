<?php

namespace app\models;

use yii\data\ActiveDataProvider;

/**
 * HomeworkSearch represents the model behind the search form of `app\models\Homework`.
 */
class HomeworkSearch extends Homework
{
    public function rules(): array
    {
        return [
            [['id', 'lesson_id', 'author_id'], 'integer'],
            [['title', 'description', 'created_at', 'deadline_at'], 'safe'],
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
            Homework::find(),
            $params,
            [
                'id',
                'lesson_id',
                'author_id',
                'created_at',
                'deadline_at',
            ],
            [
                'title',
                'description',
            ],
            $formName
        );
    }
}
