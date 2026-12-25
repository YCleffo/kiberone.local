<?php

namespace backend\tests\unit;

use backend\services\cps\CpsResultService;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

/**
 * CpsResultService возвращает доменные результаты (success/code/status),
 * envelope-adapter остаётся за контроллером.
 */
final class CpsResultServiceTest extends TestCase
{
    use \backend\tests\unit\Support\FunctionalDbTestSupport;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::bootFunctionalApplication();
    }

    public static function tearDownAfterClass(): void
    {
        self::restoreFunctionalApplication();
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetFunctionalState();
        $this->beginFunctionalTransaction();
    }

    protected function tearDown(): void
    {
        $this->rollbackFunctionalTransaction();
        $this->resetFunctionalState();
        parent::tearDown();
    }

    public function testSaveValidatesHistoryIsIdempotentAndSelectsBest(): void
    {
        $student = $this->createStudent('cpssvc');
        $owner = ['student_id' => (int)$student->id];
        $service = new CpsResultService();

        // Некорректные параметры отклоняются доменной ошибкой валидации.
        $invalid = $service->save($owner, [
            'attempt_id' => bin2hex(random_bytes(16)),
            'mode' => 'speed',
            'target' => 3,
            'clicks' => 5,
            'elapsed_ms' => 3000,
        ]);
        self::assertFalse($invalid['success']);
        self::assertSame('validation_error', $invalid['code']);
        self::assertSame(422, $invalid['status']);

        $attempt = [
            'attempt_id' => bin2hex(random_bytes(16)),
            'mode' => 'time',
            'target' => 5,
            'clicks' => 40,
            'elapsed_ms' => 5000,
        ];
        $first = $service->save($owner, $attempt);
        self::assertTrue($first['success']);
        self::assertSame(8.0, $first['record']['cps']);
        self::assertCount(1, $first['records']);

        // Повтор той же попытки идемпотентен: тот же рекорд, одна запись.
        $retry = $service->save($owner, $attempt);
        self::assertTrue($retry['success']);
        self::assertSame($first['record']['id'], $retry['record']['id']);
        self::assertCount(1, $retry['records']);

        // Тот же attempt_id с другими метриками — конфликт.
        $conflict = $service->save($owner, array_merge($attempt, ['clicks' => 41]));
        self::assertFalse($conflict['success']);
        self::assertSame('conflict', $conflict['code']);
        self::assertSame(409, $conflict['status']);

        // Более быстрая попытка того же режима становится best.
        $clicksSlow = $service->save($owner, [
            'attempt_id' => bin2hex(random_bytes(16)),
            'mode' => 'clicks',
            'target' => 10,
            'clicks' => 10,
            'elapsed_ms' => 3000,
        ]);
        self::assertTrue($clicksSlow['success']);
        $clicksFast = $service->save($owner, [
            'attempt_id' => bin2hex(random_bytes(16)),
            'mode' => 'clicks',
            'target' => 10,
            'clicks' => 10,
            'elapsed_ms' => 1000,
        ]);
        self::assertTrue($clicksFast['success']);
        self::assertCount(3, $clicksFast['records']);
        $bestClicks = array_values(array_filter(
            $clicksFast['best'],
            static fn (array $row): bool => $row['mode'] === 'clicks' && $row['target'] === 10
        ))[0];
        self::assertSame(1000, $bestClicks['elapsed_ms']);

        // История ограничена аккаунтом владельца.
        $staff = $this->createAdmin('admin');
        self::assertSame([], $service->history(['admin_id' => (int)$staff->id])['records']);
    }

    public function testDeleteAndClearReturnDomainResults(): void
    {
        $student = $this->createStudent('cpssvcdel');
        $owner = ['student_id' => (int)$student->id];
        $service = new CpsResultService();

        $attempt = static fn (): array => [
            'attempt_id' => bin2hex(random_bytes(16)),
            'mode' => 'clicks',
            'target' => 10,
            'clicks' => 10,
            'elapsed_ms' => 1200,
        ];

        $first = $service->save($owner, $attempt());
        $second = $service->save($owner, $attempt());
        self::assertTrue($first['success']);
        self::assertTrue($second['success']);

        // Удаление чужого/несуществующего рекорда — not_found.
        $missing = $service->delete($owner, 99999999);
        self::assertFalse($missing['success']);
        self::assertSame('not_found', $missing['code']);
        self::assertSame(404, $missing['status']);

        $deleted = $service->delete($owner, (int)$first['record']['id']);
        self::assertTrue($deleted['success']);
        self::assertCount(1, $deleted['records']);

        $cleared = $service->clear($owner);
        self::assertTrue($cleared['success']);
        self::assertSame([], $cleared['records']);
        self::assertSame([], $service->history($owner)['records']);
    }
}