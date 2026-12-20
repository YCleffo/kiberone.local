<?php

namespace backend\components;

final class Pagination
{
    public const CHAT_DEFAULT = 100;
    public const CHAT_CONTEXT_DEFAULT = 60;
    public const CHAT_CONTEXT_MIN = 10;
    public const CHAT_CONTEXT_MAX = 120;
    public const PARENTS_DEFAULT = 50;
    public const MAX_LIMIT = 200;

    public static function clamp(int $limit, int $max = self::MAX_LIMIT, int $min = 1): int
    {
        return min($max, max($min, $limit));
    }

    public static function parentsLimit(array $query): int
    {
        return self::clamp((int)($query['limit'] ?? $query['pageSize'] ?? $query['per_page'] ?? self::PARENTS_DEFAULT));
    }
}
