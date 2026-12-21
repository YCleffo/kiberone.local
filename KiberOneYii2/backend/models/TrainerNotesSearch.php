<?php

namespace app\models;

use app\models\TrainerNotes;
use yii\data\ActiveDataProvider;

/**
 * TrainerNotesSearch represents the model behind the search form of `app\models\TrainerNotes`.
 */
class TrainerNotesSearch extends TrainerNotes
{
    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['id', 'student_id', 'group_id', 'admin_id'], 'integer'],
            [['date', 'note', 'created_at', 'updated_at'], 'safe'],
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
            TrainerNotes::find(),
            $params,
            [
            'id',
            'student_id',
            'group_id',
            'date',
            'admin_id',
            'created_at',
            'updated_at',
        ],
            [
            'note',
        ],
            $formName
        );
    }
}
