<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class AuditOptimizeAndBackupTest extends TestCase
{
    private function repoFile(string $relativePath): string
    {
        $path = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $contents = file_get_contents($path);
        self::assertIsString($contents, "File not found: {$path}");
        return $contents;
    }

    private function projectFile(string $relativePath): string
    {
        $path = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $contents = file_get_contents($path);
        self::assertIsString($contents, "File not found: {$path}");
        return $contents;
    }

    public function testMaintenanceControllerProvidesOptimizeAction(): void
    {
        $controller = $this->repoFile('console/controllers/MaintenanceController.php');

        $this->assertStringContainsString('public function actionOptimize(): int', $controller);
        $this->assertStringContainsString('OPTIMIZE_TABLE', $controller);
        $this->assertStringContainsString("'audit_event'", $controller);
        $this->assertStringContainsString("'security_event'", $controller);
        $this->assertStringContainsString('OPTIMIZE TABLE', $controller);
        $this->assertStringContainsString('table_missing', $controller);
        $this->assertStringContainsString('information_schema.tables', $controller);
        $this->assertStringContainsString('data_length', $controller);
        $this->assertStringContainsString('index_length', $controller);
        $this->assertStringContainsString('data_free', $controller);
        $this->assertStringContainsString('information_schema_stats_expiry', $controller);
        $this->assertStringContainsString("'before'", $controller);
        $this->assertStringContainsString("'after'", $controller);
        $this->assertStringContainsString("'status' => 'optimized'", $controller);
        $this->assertStringContainsString("'status' => 'error'", $controller);
        $this->assertStringContainsString('maintenance_optimize_table_failed', $controller);
    }

    public function testOptimizeSupportIsDocumentedInCronAndDeployGuide(): void
    {
        $cron = $this->projectFile('scripts/shared-hosting/cron.example');
        $deploy = $this->projectFile('scripts/shared-hosting/DEPLOY.md');

        $this->assertMatchesRegularExpression(
            '/^[^\n]*\bmaintenance\/optimize\b[^\n]*$/m',
            $cron
        );
        $this->assertMatchesRegularExpression(
            '/^15 4 \* \* 0 .*maintenance\/optimize/m',
            $cron
        );
        $this->assertStringContainsString('maintenance/optimize', $deploy);
        $this->assertStringContainsString('OPTIMIZE TABLE', $deploy);
        $this->assertStringContainsString('InnoDB', $deploy);
        $this->assertStringContainsString('DATA_FREE', $deploy);
        $this->assertStringContainsString('maintenance/cleanup', $deploy);
    }

    public function testSharedHostingBackupScriptAndBundleReferenceRemainValid(): void
    {
        $backupScript = $this->projectFile('scripts/shared-hosting/backup.sh');
        $build = $this->projectFile('scripts/build-shared-hosting.mjs');

        $this->assertStringStartsWith('#!/bin/sh', $backupScript);
        $this->assertStringContainsString('mysqldump', $backupScript);
        $this->assertStringContainsString('private-media', $backupScript);
        $this->assertStringContainsString('database.sql', $build);
    }
}
