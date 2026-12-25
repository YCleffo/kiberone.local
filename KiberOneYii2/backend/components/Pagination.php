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
    /**
     * Потолок клиентских списков, загружающих весь справочник одним запросом
     * (массовые операции и фильтрация на клиенте). Явное поведение вместо
     * неограниченного лимита: справочник не превышает FULL_LIST записей.
     */
    public const FULL_LIST = 10000;

    public static function clamp(int $limit, int $max = self::MAX_LIMIT, int $min = 1): int
    {
        return min($max, max($min, $limit));
    }

    public static function parentsLimit(array $query): int
    {
        return self::clamp((int)($query['limit'] ?? $query['pageSize'] ?? $query['per_page'] ?? self::PARENTS_DEFAULT));
    }

    /**
     * Лимит клиентского списка: весь справочник в пределах FULL_LIST.
     */
    public static function fullListLimit(array $query): int
    {
        return self::clamp((int)($query['limit'] ?? self::FULL_LIST), self::FULL_LIST, 1);
    }

    /**
     * Единый формат пагинации в ответах API.
     *
     * @return array<string,int>
     */
    public static function meta(int $page, int $limit, int $total): array
    {
        return [
            'page' => $page,
            'limit' => $limit,
            'pageSize' => $limit,
            'total' => $total,
            'total_pages' => $limit > 0 ? (int)ceil($total / $limit) : 0,
        ];
    }
}
