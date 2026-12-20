<?php

namespace backend\components;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class ApiDateTime
{
    public const TIME_ZONE = 'Asia/Yekaterinburg';

    public static function storage(mixed $value): ?string
    {
        if ($value === null || (is_string($value) && in_array(trim($value), ['', 'null'], true))) {
            return null;
        }
        $date = self::parse($value);
        if ($date === null) {
            throw new InvalidArgumentException('Некорректный формат даты и времени.');
        }
        return $date->format('Y-m-d H:i:s');
    }

    public static function iso(mixed $value): ?string
    {
        return self::parse($value)?->format('Y-m-d\TH:i:sP');
    }

    private static function parse(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $zone = new DateTimeZone(self::TIME_ZONE);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})?$/D', trim($value), $parts)) {
            return null;
        }
        [, $year, $month, $day, $hour, $minute] = $parts;
        $second = $parts[6] ?? '00';
        $offset = $parts[7] ?? '';
        if (!checkdate((int)$month, (int)$day, (int)$year) || $hour > 23 || $minute > 59 || (int)$second > 59) {
            return null;
        }
        if ($offset !== '' && $offset !== 'Z' && ((int)substr($offset, 1, 2) > 23 || (int)substr($offset, -2) > 59)) {
            return null;
        }
        $wall = sprintf('%s-%s-%s %s:%s:%02d', $year, $month, $day, $hour, $minute, (int)$second);
        $date = new DateTimeImmutable($wall . $offset, $zone);
        if ($offset === '' && $date->format('Y-m-d H:i:s') !== $wall) {
            return null;
        }
        return $date->setTimezone($zone);
    }
}
