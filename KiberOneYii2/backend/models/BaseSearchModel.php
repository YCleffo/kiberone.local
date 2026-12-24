<?php

namespace app\models;

use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\ActiveQuery;
use yii\validators\NumberValidator;

final class BaseSearchModel
{
    public static function searchScenarios(Model $model): array
    {
        $scenarios = [Model::SCENARIO_DEFAULT => []];

        foreach ($model->getValidators() as $validator) {
            foreach ($validator->on as $scenario) {
                $scenarios[$scenario] = [];
            }
            foreach ($validator->except as $scenario) {
                $scenarios[$scenario] = [];
            }
        }

        $names = array_keys($scenarios);
        foreach ($model->getValidators() as $validator) {
            if (empty($validator->on) && empty($validator->except)) {
                foreach ($names as $name) {
                    foreach ($validator->attributes as $attribute) {
                        $scenarios[$name][$attribute] = $attribute;
                    }
                }
                continue;
            }

            if (empty($validator->on)) {
                foreach ($names as $name) {
                    if (!in_array($name, $validator->except, true)) {
                        foreach ($validator->attributes as $attribute) {
                            $scenarios[$name][$attribute] = $attribute;
                        }
                    }
                }
                continue;
            }

            foreach ($validator->on as $name) {
                foreach ($validator->attributes as $attribute) {
                    $scenarios[$name][$attribute] = $attribute;
                }
            }
        }

        return $scenarios;
    }

    /**
     * @param Model $model
     * @param ActiveQuery $query
     * @param array $params
     * @param string[] $exactAttributes
     * @param string[] $likeAttributes
     * @param string|null $formName
     * @param array $dataProviderConfig
     */
    public static function search(
        Model $model,
        ActiveQuery $query,
        array $params,
        array $exactAttributes,
        array $likeAttributes = [],
        ?string $formName = null,
        array $dataProviderConfig = []
    ): ActiveDataProvider {
        $dataProvider = new ActiveDataProvider(array_merge([
            'query' => $query,
        ], $dataProviderConfig));

        $model->load($params, $formName);
        self::sanitizeIntegerFilters($model);

        foreach ($exactAttributes as $attribute) {
            $query->andFilterWhere([$attribute => self::value($model, $attribute)]);
        }

        foreach ($likeAttributes as $attribute) {
            $query->andFilterWhere(['like', $attribute, self::value($model, $attribute)]);
        }

        return $dataProvider;
    }

    /**
     * Фильтры — не граница валидации: нечисловые значения для integer-атрибутов
     * молча игнорируются, вместо провала всего поиска с ошибкой в строке фильтров.
     * Safe-ограничение загрузки остаётся на стороне Model::load().
     */
    private static function sanitizeIntegerFilters(Model $model): void
    {
        foreach ($model->getValidators() as $validator) {
            if (!($validator instanceof NumberValidator) || !$validator->integerOnly) {
                continue;
            }

            foreach ($validator->attributes as $attribute) {
                $value = self::value($model, $attribute);
                if ($value === null || $value === '' || is_numeric($value)) {
                    continue;
                }

                $model->{$attribute} = null;
            }
        }
    }

    private static function value(Model $model, string $attribute): mixed
    {
        if ($model->canGetProperty($attribute) || method_exists($model, 'hasAttribute') && $model->hasAttribute($attribute)) {
            return $model->{$attribute};
        }

        return null;
    }
}
