<?php

namespace backend\components\crud;

use Closure;
use yii\grid\ActionColumn;
use yii\grid\CheckboxColumn;
use yii\grid\SerialColumn;
use yii\helpers\Html;

class CrudGridConfig
{
    /** Минимальные ширины первых колонок списков, px (ширины задаёт PHP, не CSS). */
    public const MIN_WIDTH_SERIAL = 34;
    public const MIN_WIDTH_ID = 48;

    public static function serialColumn(): array
    {
        $style = 'min-width: ' . self::MIN_WIDTH_SERIAL . 'px; width: ' . self::MIN_WIDTH_SERIAL . 'px;';

        return [
            'class' => SerialColumn::class,
            'headerOptions' => ['class' => 'grid-serial', 'style' => $style],
            'contentOptions' => ['class' => 'grid-serial', 'style' => $style],
        ];
    }

    public static function idColumn(int $minWidth = self::MIN_WIDTH_ID): array
    {
        $style = 'min-width: ' . $minWidth . 'px; width: ' . $minWidth . 'px;';

        return [
            'attribute' => 'id',
            'headerOptions' => ['class' => 'grid-id', 'style' => $style],
            'contentOptions' => ['class' => 'grid-id', 'style' => $style],
        ];
    }

    /**
     * Сужает колонку "id" в конфиге колонки: строковый вид 'id' заменяется
     * полностью, массивный вид дополняется шириной в заголовке и ячейках.
     */
    public static function applyIdWidth(array|string $column): array|string
    {
        if ($column === 'id') {
            return self::idColumn();
        }

        if (is_array($column) && ($column['attribute'] ?? null) === 'id' && empty($column['class'])) {
            $style = 'min-width: ' . self::MIN_WIDTH_ID . 'px; width: ' . self::MIN_WIDTH_ID . 'px;';
            $column['headerOptions'] = array_merge($column['headerOptions'] ?? [], ['class' => 'grid-id', 'style' => $style]);
            $column['contentOptions'] = array_merge($column['contentOptions'] ?? [], ['class' => 'grid-id', 'style' => $style]);
        }

        return $column;
    }

    public static function checkboxColumn(?Closure $valueCallback = null): array
    {
        $resolveValue = static function (object|array $model) use ($valueCallback): mixed {
            if ($valueCallback !== null) {
                return $valueCallback($model);
            }

            return $model->id ?? $model->primaryKey ?? null;
        };

        return [
            'class' => CheckboxColumn::class,
            'headerOptions' => ['class' => 'checkbox-column grid-checkbox'],
            'contentOptions' => ['class' => 'checkbox-column grid-checkbox'],
            'checkboxOptions' => static function (object|array $model) use ($resolveValue): array {
                return ['value' => $resolveValue($model)];
            },
            'content' => static function (object|array $model) use ($resolveValue): string {
                return Html::tag(
                    'label',
                    Html::checkbox('selection[]', false, [
                        'value' => $resolveValue($model),
                        'class' => 'checkbox-in-cell',
                        'aria-label' => 'Выбрать запись',
                    ]),
                    ['class' => 'checkbox-label-all']
                );
            },
            'header' => Html::tag(
                'label',
                Html::checkbox('selection_all', false, [
                    'class' => 'checkbox-in-cell-all',
                    'aria-label' => 'Выбрать все записи на странице',
                ]),
                ['class' => 'checkbox-label-all']
            ),
        ];
    }

    public static function actionColumn(?Closure $urlCreator = null, string $template = '<div class="f g24">{view} {update} {delete}</div>'): array
    {
        $column = [
            'class' => ActionColumn::class,
            'header' => 'Действия',
            'template' => $template,
            'icons' => [
                'eye-open' => '<svg aria-hidden="true"><use href="#icon-eye"></use></svg>',
                'pencil' => '<svg aria-hidden="true"><use href="#icon-edit"></use></svg>',
                'trash' => '<svg aria-hidden="true"><use href="#icon-trash"></use></svg>',
            ],
            'headerOptions' => ['class' => 'grid-actions'],
            'contentOptions' => ['class' => 'action-column grid-actions'],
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
            $result[] = self::applyIdWidth($column);
        }

        if ($withCheckbox) {
            $result[] = self::checkboxColumn($checkboxValueCallback);
        }

        if ($withActions) {
            $result[] = self::actionColumn($urlCreator, $actionTemplate);
        }

        return $result;
    }

    /**
     * Связанный объект в колонке: данные ссылкой, идентификатор рядом.
     * Без идентификатора — заглушка, как в остальных колонках.
     */
    public static function refLink(?string $name, ?int $id, array $url): string
    {
        if ($id === null || $id <= 0) {
            return '<span class="not-set">(не задано)</span>';
        }

        $label = Html::encode($name !== null && $name !== '' ? $name : '#' . $id);

        return Html::a($label, $url) . ' <span class="ref-id">#' . $id . '</span>';
    }
}
