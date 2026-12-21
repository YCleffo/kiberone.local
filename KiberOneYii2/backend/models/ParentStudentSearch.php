<?php

namespace app\models;

use app\models\ParentStudent;
use yii\data\ActiveDataProvider;

/**
 * ParentStudentSearch represents the model behind the search form of `app\models\ParentStudent`.
 */
class ParentStudentSearch extends ParentStudent
{
    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['id', 'parent_id', 'student_id'], 'integer'],
            [['relation'], 'safe'],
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
     * @param string|null $formName Form name to be used into `->load()` method.
     *
     * @return ActiveDataProvider
     */
    public function search($params, $formName = null)
    {
        return BaseSearchModel::search(
            $this,
            ParentStudent::find(),
            $params,
            [
            'id',
            'parent_id',
            'student_id',
        ],
            [
            'relation',
        ],
            $formName
        );
    }
}
