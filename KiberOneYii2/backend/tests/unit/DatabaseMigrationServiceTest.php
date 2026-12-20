<?php

namespace backend\tests\unit;

use backend\services\maintenance\DatabaseMigrationService;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\console\Application;
use yii\db\Connection;

final class DatabaseMigrationServiceTest extends TestCase
{
    private Connection $db;
    private string $path;
    private ?\yii\base\Application $previousApplication = null;
    private string $previousCommonAlias;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousApplication = Yii::$app;
        $app = new Application([
            'id' => 'database-migration-service-test',
            'basePath' => dirname(__DIR__, 2),
            'components' => ['db' => ['class' => Connection::class, 'dsn' => 'sqlite::memory:']],
        ]);
        $this->db = $app->db;
        $this->db->open();
        $this->path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kiberone-migrations-' . bin2hex(random_bytes(6));
        mkdir($this->path);
        $this->previousCommonAlias = Yii::getAlias('@common');
        Yii::setAlias('@common', $this->path . DIRECTORY_SEPARATOR . 'common');
    }

    protected function tearDown(): void
    {
        $this->db->close();
        Yii::$app = $this->previousApplication;
        Yii::setAlias('@common', $this->previousCommonAlias);
        foreach (glob($this->path . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
            unlink($file);
        }
        $lockPath = $this->path . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'db-migrations.lock';
        if (is_file($lockPath)) {
            unlink($lockPath);
            rmdir(dirname($lockPath));
        }
        rmdir($this->path);
        parent::tearDown();
    }

    public function testFailedMigrationStopsQueueAndResumesInOrder(): void
    {
        $first = 'm991001_000001_service_probe_first';
        $second = 'm991001_000002_service_probe_second';
        $third = 'm991001_000003_service_probe_third';
        $this->writeMigration($first, '$this->createTable("probe_first", ["id" => $this->primaryKey()]); return true;',
            '$this->dropTable("probe_first"); return true;');
        $this->writeMigration($second, 'if ($this->db->schema->getTableSchema("retry_gate", true) === null) return false; return true;',
            'return true;');
        $this->writeMigration($third, '$this->createTable("probe_third", ["id" => $this->primaryKey()]); return true;',
            '$this->dropTable("probe_third"); return true;');
        $service = new DatabaseMigrationService($this->db, $this->path);

        $failed = $service->applyPending();
        self::assertFalse($failed['success']);
        self::assertSame($second, $failed['failed']['version']);
        self::assertSame([$first], array_keys($service->appliedHistory()));
        self::assertNull($this->db->schema->getTableSchema('probe_third', true));

        $this->db->createCommand()->createTable('retry_gate', ['id' => 'integer'])->execute();
        $retry = $service->applyPending();
        self::assertTrue($retry['success']);
        self::assertSame([$second, $third], array_column($retry['applied'], 'version'));
        self::assertSame([], $service->applyPending()['applied']);

        $rollback = $service->rollbackLast();
        self::assertTrue($rollback['success']);
        self::assertSame($third, $rollback['applied'][0]['version']);
        self::assertArrayNotHasKey($third, $service->appliedHistory());
        self::assertNull($this->db->schema->getTableSchema('probe_third', true));
    }

    public function testUnreadableHistoryDoesNotRunAnyMigrations(): void
    {
        $version = 'm991002_000001_service_probe_history';
        $this->writeMigration($version, '$this->createTable("probe_history", ["id" => $this->primaryKey()]); return true;',
            'return true;');
        $this->db->createCommand()->createTable('migration', ['version' => 'varchar(180) PRIMARY KEY'])->execute();
        $service = new DatabaseMigrationService($this->db, $this->path);

        self::assertNotEmpty($service->status()['error']);
        self::assertFalse($service->summary()['is_up_to_date']);
        self::assertFalse($service->applyPending()['success']);
        self::assertFalse($service->rollbackLast()['success']);
        self::assertNull($this->db->schema->getTableSchema('probe_history', true));
    }

    public function testMissingMigrationFilesAreNotReportedAsUpToDate(): void
    {
        $service = new DatabaseMigrationService($this->db, $this->path);

        self::assertNotEmpty($service->status()['error']);
        self::assertFalse($service->summary()['is_up_to_date']);
        self::assertFalse($service->applyPending()['success']);
        self::assertFalse($service->migrationTableExists());
    }

    private function writeMigration(string $version, string $up, string $down): void
    {
        file_put_contents(
            $this->path . DIRECTORY_SEPARATOR . $version . '.php',
            "<?php\nclass {$version} extends \\yii\\db\\Migration {\n"
            . "public function up(): bool { {$up} }\n"
            . "public function down(): bool { {$down} }\n}\n"
        );
    }
}
