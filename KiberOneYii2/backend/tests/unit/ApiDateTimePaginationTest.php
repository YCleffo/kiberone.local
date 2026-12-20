<?php

namespace backend\tests\unit;

use backend\components\ApiDateTime;
use backend\components\Pagination;
use PHPUnit\Framework\TestCase;

final class ApiDateTimePaginationTest extends TestCase
{
    public function testSchoolTimeContract(): void
    {
        self::assertSame('2026-12-19 02:30:00', ApiDateTime::storage('2026-12-18T21:30:00Z'));
        self::assertSame('2026-12-19 10:30:00', ApiDateTime::storage('2026-12-19T07:30:00+02:00'));
        self::assertSame('2026-12-19T10:30:00+05:00', ApiDateTime::iso('2026-12-19 10:30:00'));
        self::assertNull(ApiDateTime::storage(null));
        self::assertNull(ApiDateTime::storage(''));
        foreach (['2026-02-30T10:00:00Z', '2026-12-19T24:00', '2026-12-19T10:60', 'tomorrow', []] as $invalid) {
            try {
                ApiDateTime::storage($invalid);
                self::fail('Invalid datetime accepted');
            } catch (\InvalidArgumentException $exception) {
                self::assertNotEmpty($exception->getMessage());
            }
        }
    }

    public function testPaginationDefaultsAndBounds(): void
    {
        self::assertSame(100, Pagination::CHAT_DEFAULT);
        self::assertSame(50, Pagination::parentsLimit([]));
        self::assertSame(200, Pagination::parentsLimit(['pageSize' => 999]));
        self::assertSame(1, Pagination::parentsLimit(['per_page' => 0]));
        self::assertSame(10, Pagination::clamp(0, Pagination::CHAT_CONTEXT_MAX, Pagination::CHAT_CONTEXT_MIN));
        self::assertSame(120, Pagination::clamp(200, Pagination::CHAT_CONTEXT_MAX, Pagination::CHAT_CONTEXT_MIN));
    }
}
