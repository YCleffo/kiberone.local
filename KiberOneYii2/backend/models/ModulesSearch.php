<?php

namespace app\models;

use yii\data\ActiveDataProvider;

/**
 * ModulesSearch represents the model behind the search form of `app\models\Module`.
 */
class ModulesSearch extends Module
{
    public function rules(): array
    {
        return [
            [['id', 'lessons_count'], 'integer'],
            [['name', 'description'], 'safe'],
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
            Module::find(),
            $params,
            [
                'id',
                'lessons_count',
            ],
            [
                'name',
                'description',
            ],
            $formName
        );
    }
}
