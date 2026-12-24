<?php

namespace backend\services\csv;

/**
 * Защита CSV от formula injection: значения, начинающиеся с =, +, -, @,
 * табуляции или CR, трактуются Excel/Sheets как формулы (DDE/фишинг),
 * поэтому такие значения префиксуются апострофом.
 */
final class CsvValueSanitizer
{
    public static function sanitize(?string $value): string
    {
        $value = (string)$value;
        if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }
}