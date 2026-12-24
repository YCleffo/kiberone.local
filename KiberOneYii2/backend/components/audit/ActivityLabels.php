<?php

namespace backend\components\audit;

/**
 * Русские метки для колонок журнала действий и событий безопасности
 * (actor_type, result). Неизвестные значения возвращаются как есть —
 * вызывающий код сам экранирует результат.
 */
final class ActivityLabels
{
    /**
     * Значения actor_type, которые пишут AuditContext и PrincipalResolver.
     */
    public const ACTOR_TYPES = [
        'staff' => 'Сотрудник',
        'admin' => 'Администратор',
        'parent' => 'Родитель',
        'student' => 'Ученик',
        'system' => 'Система',
    ];

    /**
     * Значения result, которые пишут AuditService и SecurityEventService.
     */
    public const RESULTS = [
        'success' => 'успешно',
        'failure' => 'Ошибка',
        'denied' => 'Запрещено',
    ];

    public static function actorType(?string $actorType): string
    {
        $actorType = (string)$actorType;

        return self::ACTOR_TYPES[$actorType] ?? $actorType;
    }

    public static function result(?string $result): string
    {
        $result = (string)$result;

        return self::RESULTS[$result] ?? $result;
    }
}