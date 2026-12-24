<?php

namespace backend\components\crud;

use yii\helpers\Html;

/**
 * Рендер статусных значений в виде цветных плашек .status-badge с русскими метками.
 *
 * Паттерн, переиспользуемый из списка AttendanceController: span.status-badge
 * с классом-вариантом (--ok/--bad/--warn/--info в layout-home.css,
 * --pending/--warning/--success/--danger в myStyle.css). Неизвестные значения
 * показываются как есть (HTML-экранируются).
 */
final class StatusBadge
{
    private function __construct()
    {
    }

    /**
     * Плашка для «сырого» значения из БД.
     *
     * @param string|null $value значение колонки status/type и т.п.
     * @param array<string, array{0: string, 1: string}> $map карта «значение => [русская метка, вариант]»
     * @param string $defaultVariant вариант плашки для неизвестных значений
     */
    public static function render(?string $value, array $map, string $defaultVariant = 'info'): string
    {
        $raw = (string)$value;
        $entry = $map[$raw] ?? null;

        return self::html($entry[0] ?? $raw, $entry[1] ?? $defaultVariant);
    }

    /**
     * Плашка с готовой меткой и вариантом — для вычисляемых статусов
     * (например, «Активен/Истек/Использован» у приглашений).
     */
    public static function html(string $label, string $variant): string
    {
        return Html::tag(
            'span',
            Html::encode($label),
            ['class' => 'status-badge status-badge--' . $variant]
        );
    }
}