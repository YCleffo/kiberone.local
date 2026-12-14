<?php

namespace backend\components\crud;

use Closure;
use yii\grid\ActionColumn;
use yii\grid\CheckboxColumn;
use yii\grid\SerialColumn;
use yii\helpers\Html;

class CrudGridConfig
{
    public static function serialColumn(): array
    {
        return ['class' => SerialColumn::class];
    }

    public static function checkboxColumn(?Closure $valueCallback = null): array
    {
        $resolveValue = static function ($model) use ($valueCallback) {
            if ($valueCallback !== null) {
                return $valueCallback($model);
            }

            return $model->id ?? $model->primaryKey ?? null;
        };

        return [
            'class' => CheckboxColumn::class,
            'checkboxOptions' => static function ($model) use ($resolveValue): array {
                return ['value' => $resolveValue($model)];
            },
            'content' => static function ($model) use ($resolveValue): string {
                return Html::tag(
                    'label',
                    Html::checkbox('selection[]', false, [
                        'value' => $resolveValue($model),
                        'class' => 'checkbox-in-cell',
                    ]),
                    ['class' => 'checkbox-label-all']
                );
            },
            'header' => Html::tag(
                'label',
                Html::checkbox('selection_all', false, [
                    'class' => 'checkbox-in-cell-all',
                ]),
                ['class' => 'checkbox-label-all']
            ),
        ];
    }

    public static function actionColumn(?Closure $urlCreator = null, string $template = '<div class="f g24">{view} {update} {delete}</div>'): array
    {
        $column = [
            'class' => ActionColumn::class,
            'template' => $template,
        ];

        if ($urlCreator !== null) {
            $column['urlCreator'] = $urlCreator;
        }

        return $column;
    }

    public static function columns(
        array $columns,
        bool $withSerial = true,
        bool $withCheckbox = false,
        bool $withActions = true,
        ?Closure $urlCreator = null,
        ?Closure $checkboxValueCallback = null,
        string $actionTemplate = '<div class="f g24">{view} {update} {delete}</div>'
    ): array {
        $result = [];

        if ($withSerial) {
            $result[] = self::serialColumn();
        }

        foreach ($columns as $column) {
            $result[] = $column;
        }

        if ($withCheckbox) {
            $result[] = self::checkboxColumn($checkboxValueCallback);
        }

        if ($withActions) {
            $result[] = self::actionColumn($urlCreator, $actionTemplate);
        }

        return $result;
    }
}
