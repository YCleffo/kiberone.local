<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class SecurityHeadersRateLimitTest extends TestCase
{
    public function testSharedHostingHtaccessHasHttpsAndSecurityHeaders(): void
    {
        $htaccess = $this->projectFile('scripts/shared-hosting/.htaccess');

        $this->assertStringContainsString('RewriteEngine On', $htaccess);
        $this->assertStringContainsString('^\.well-known/acme-challenge/', $htaccess);
        $this->assertStringContainsString('HTTP:X-Forwarded-Proto', $htaccess);
        $this->assertStringContainsString('https://%{HTTP_HOST}%{REQUEST_URI}', $htaccess);
        $this->assertStringContainsString('R=301', $htaccess);
        $this->assertStringContainsString('KIBERONE_HTTPS', $htaccess);
        $this->assertStringContainsString('Strict-Transport-Security', $htaccess);
        $this->assertStringContainsString('max-age=31536000', $htaccess);
        $this->assertStringContainsString('X-Frame-Options "DENY"', $htaccess);
        $this->assertStringContainsString('X-Content-Type-Options "nosniff"', $htaccess);
        $this->assertStringContainsString('Referrer-Policy "strict-origin-when-cross-origin"', $htaccess);
        $this->assertStringContainsString('Cross-Origin-Opener-Policy "same-origin"', $htaccess);
        $this->assertStringContainsString('microphone=(self)', $htaccess);
        $this->assertStringContainsString("frame-ancestors 'none'", $htaccess);
        $this->assertStringContainsString("default-src 'self'", $htaccess);
        $this->assertStringContainsString("media-src 'self' blob: data:", $htaccess);
        $this->assertStringContainsString("img-src 'self' data: blob:", $htaccess);
    }

    public function testRootHtaccessNoLongerUsesLegacyHostRedirects(): void
    {
        $htaccess = $this->repoFile('.htaccess');

        $this->assertStringContainsString('Options -Indexes', $htaccess);
        $this->assertStringContainsString('HTTP:X-Forwarded-Proto', $htaccess);
        $this->assertStringNotContainsString('frontend/web', $htaccess);
        $this->assertStringNotContainsString('/backend/web/$1', $htaccess);
        $this->assertStringNotContainsString('admin.kiber', $htaccess);
        $this->assertStringNotContainsString('#write', $htaccess);
    }

    public function testParentRegistrationUsesRateLimitsAndMinimalSearchPayload(): void
    {
        $service = $this->repoFile('backend/services/parent/ParentRegistrationService.php');
        $controller = $this->repoFile('backend/controllers/api/v1/parent/RegistrationController.php');

        $this->assertStringContainsString('RateLimitService', $service);
        $this->assertStringContainsString('parent.find_child.ip', $service);
        $this->assertStringContainsString('parent.find_child.query', $service);
        $this->assertStringContainsString('parent.register.ip', $service);
        $this->assertStringContainsString('parent.register.email', $service);
        $this->assertStringContainsString('FIND_CHILD_IP_MAX_ATTEMPTS = 12', $service);
        $this->assertStringContainsString('FIND_CHILD_IP_WINDOW_SECONDS = 60', $service);
        $this->assertStringContainsString('REGISTER_IP_MAX_ATTEMPTS = 5', $service);
        $this->assertStringContainsString('REGISTER_IP_WINDOW_SECONDS = 600', $service);
        $this->assertStringContainsString("'code' => 'rate_limited'", $service);
        $this->assertStringContainsString("'status' => 429", $service);
        $this->assertStringContainsString("'retry_after'", $service);
        $this->assertStringContainsString('rate_limit_unavailable', $service);
        $this->assertStringContainsString("'id' => (int) \$student->id", $service);
        $this->assertStringContainsString("'first_name' => \$student->first_name", $service);
        $this->assertStringContainsString("'last_name' => \$student->last_name", $service);
        $this->assertStringNotContainsString('currentGroup', $service);
        $this->assertStringNotContainsString("'group' =>", $service);
        $this->assertStringContainsString("->select(['id', 'first_name', 'last_name'])", $service);

        $this->assertStringContainsString('Retry-After', $controller);
        $this->assertStringContainsString('429', $controller);
        $this->assertStringContainsString('validation_error', $controller);
    }

    public function testHealthControllerIsPublicAndNeverLeaksErrors(): void
    {
        $controller = $this->repoFile('backend/controllers/api/v1/HealthController.php');

        $this->assertStringContainsString('class HealthController extends BaseApiController', $controller);
        $this->assertStringContainsString("'index' => ['GET', 'OPTIONS']", $controller);
        $this->assertStringContainsString("['index']", $controller);
        $this->assertStringContainsString('SELECT 1', $controller);
        $this->assertStringContainsString('503', $controller);
        $this->assertStringContainsString("'status' => 'degraded'", $controller);
        $this->assertStringContainsString('health_check_db_failed', $controller);
        $this->assertStringNotContainsString('getMessage()', $controller);
    }

    public function testMaintenanceControllerProvidesBackupCleanupAndHealth(): void
    {
        $controller = $this->repoFile('console/controllers/MaintenanceController.php');

        $this->assertStringContainsString('public function actionBackup(', $controller);
        $this->assertStringContainsString('public function actionCleanup(', $controller);
        $this->assertStringContainsString('public function actionHealthCheck(', $controller);
        $this->assertStringContainsString('mysqldump', $controller);
        $this->assertStringContainsString('escapeshellarg', $controller);
        $this->assertStringContainsString('--defaults-extra-file', $controller);
        $this->assertStringContainsString('private-media', $controller);
        $this->assertStringContainsString('BACKUP_RETENTION_DAYS', $controller);
        $this->assertStringContainsString('BACKUP_DIR', $controller);
        $this->assertStringContainsString('dumpDatabaseWithPhp', $controller);
        $this->assertStringContainsString("'api_session'", $controller);
        $this->assertStringContainsString("'auth_email_challenge'", $controller);
        $this->assertStringContainsString("'email_change_challenge'", $controller);
        $this->assertStringContainsString("'password_reset_token'", $controller);
        $this->assertStringContainsString("'rate_limit_bucket'", $controller);
        $this->assertStringContainsString('expires_at', $controller);
        $this->assertStringContainsString('audit_event', $controller);
        $this->assertStringContainsString('security_event', $controller);
        $this->assertStringContainsString('AuditService', $controller);
        $this->assertStringContainsString('getTableSchema', $controller);
        $this->assertStringContainsString("'status' => \$dbOk ? 'ok' : 'degraded'", $controller);
    }

    public function testSharedHostingBackupCronAndDocsExist(): void
    {
        $backupScript = $this->projectFile('scripts/shared-hosting/backup.sh');
        $cron = $this->projectFile('scripts/shared-hosting/cron.example');
        $deploy = $this->projectFile('scripts/shared-hosting/DEPLOY.md');
        $build = $this->projectFile('scripts/build-shared-hosting.mjs');

        $this->assertStringContainsString('#!/bin/sh', $backupScript);
        $this->assertStringContainsString('mysqldump', $backupScript);
        $this->assertStringContainsString('private-media', $backupScript);
        $this->assertStringContainsString('BACKUP_RETENTION_DAYS', $backupScript);
        $this->assertStringContainsString('trap cleanup_tmp', $backupScript);

        $this->assertStringContainsString('maintenance/cleanup', $cron);
        $this->assertStringContainsString('maintenance/health-check', $cron);
        $this->assertStringContainsString('backup.sh', $cron);

        $this->assertStringContainsString('maintenance/backup', $deploy);
        $this->assertStringContainsString('maintenance/cleanup', $deploy);
        $this->assertStringContainsString('api/v1/health', $deploy);
        $this->assertStringContainsString('Strict-Transport-Security', $deploy);

        $this->assertStringContainsString("join(templates, 'backup.sh')", $build);
        $this->assertStringContainsString("join(templates, 'cron.example')", $build);
    }

    private function repoFile(string $path): string
    {
        return $this->readFile(dirname(__DIR__, 3), $path);
    }

    private function projectFile(string $path): string
    {
        return $this->readFile(dirname(__DIR__, 4), $path);
    }

    private function readFile(string $root, string $path): string
    {
        $file = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        self::assertFileExists($file);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
