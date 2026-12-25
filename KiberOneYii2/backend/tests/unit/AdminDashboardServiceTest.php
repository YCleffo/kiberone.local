<?php

namespace backend\tests\unit;

use backend\services\dashboard\AdminDashboardService;
use PHPUnit\Framework\TestCase;
use Yii;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class AdminDashboardServiceTest extends TestCase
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

    public function testBuildAggregatesStatsResourcesEnvironmentAndDatabase(): void
    {
        $before = (new AdminDashboardService())->build(true);

        $student = $this->createStudent('dashboard' . bin2hex(random_bytes(3)));
        $group = $this->createGroup('Dashboard');
        $this->attachStudentToGroup($student, $group);

        $after = (new AdminDashboardService())->build(true);

        foreach (['stats', 'resources', 'environment', 'database', 'migrations', 'schema', 'generated_at'] as $key) {
            self::assertArrayHasKey($key, $after);
        }

        self::assertGreaterThanOrEqual($before['stats']['students_total'] + 1, $after['stats']['students_total']);
        self::assertGreaterThanOrEqual($before['stats']['groups_total'] + 1, $after['stats']['groups_total']);
        self::assertGreaterThanOrEqual($before['stats']['memberships_active'] + 1, $after['stats']['memberships_active']);

        self::assertIsArray($after['stats']);
        self::assertArrayHasKey('php_version', $after['environment']);
        self::assertNotEmpty($after['database']['name']);
        self::assertGreaterThan(0, $after['database']['tables_count']);
        self::assertArrayHasKey('cpu_cores', $after['resources']);
    }

    public function testFormatBytesBoundaries(): void
    {
        self::assertSame('0 Б', AdminDashboardService::formatBytes(0));
        self::assertSame('0 Б', AdminDashboardService::formatBytes(-10));
        self::assertSame('0 Б', AdminDashboardService::formatBytes('abc'));
        self::assertSame('512 Б', AdminDashboardService::formatBytes(512));
        self::assertSame('1,0 КБ', AdminDashboardService::formatBytes(1024));
        self::assertSame('1,5 КБ', AdminDashboardService::formatBytes(1536));
        self::assertSame('1,0 МБ', AdminDashboardService::formatBytes(1024 * 1024));
        self::assertSame('2,5 ГБ', AdminDashboardService::formatBytes(2.5 * 1024 * 1024 * 1024));
    }

    public function testFormatDurationBoundaries(): void
    {
        self::assertSame('н/д', AdminDashboardService::formatDuration(null));
        self::assertSame('н/д', AdminDashboardService::formatDuration(-1));
        self::assertSame('0 мин', AdminDashboardService::formatDuration(0));
        self::assertSame('5 мин', AdminDashboardService::formatDuration(300));
        self::assertSame('1 ч 0 мин', AdminDashboardService::formatDuration(3600));
        self::assertSame('2 ч 5 мин', AdminDashboardService::formatDuration(7500));
        self::assertSame('1 д 1 ч', AdminDashboardService::formatDuration(90000));
    }
}