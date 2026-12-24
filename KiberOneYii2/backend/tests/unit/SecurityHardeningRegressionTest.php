<?php

namespace backend\tests\unit;

use backend\services\csv\CsvValueSanitizer;
use PHPUnit\Framework\TestCase;

/**
 * Тесты hardening'а из security-аудита: CSV-инъекция, агрегатный лимит
 * логина, fail-closed лимитер login-link, тайминг-выравнивание restore,
 * fail-closed валидатор прод-конфига, легаси-медиа вне webroot, защита e2e-seed.
 */
final class SecurityHardeningRegressionTest extends TestCase
{
    public function testCsvSanitizerEscapesFormulaPrefixes(): void
    {
        foreach (['=cmd|calc', '+1+1', '-2', '@SUM(A1)', "\t=1", "\r=1"] as $payload) {
            $this->assertSame("'" . $payload, CsvValueSanitizer::sanitize($payload));
        }

        $this->assertSame('Иван Иванов', CsvValueSanitizer::sanitize('Иван Иванов'));
        $this->assertSame('', CsvValueSanitizer::sanitize(''));
        $this->assertSame('123', CsvValueSanitizer::sanitize('123'));
    }

    public function testBulkExportSanitizesCsvRows(): void
    {
        $service = $this->repoFile('backend/services/staff/BulkStudentService.php');

        $this->assertStringContainsString('use backend\\services\\csv\\CsvValueSanitizer;', $service);
        $this->assertStringContainsString('array_map([CsvValueSanitizer::class, \'sanitize\'], $row)', $service);
    }

    public function testDatabaseExportDelegatesToSharedSanitizer(): void
    {
        $controller = $this->repoFile('backend/controllers/DatabaseController.php');

        $this->assertStringContainsString('use backend\\services\\csv\\CsvValueSanitizer;', $controller);
        $this->assertStringContainsString('CsvValueSanitizer::sanitize($value)', $controller);
    }

    public function testLoginHasAggregateEmailRateLimit(): void
    {
        $auth = $this->repoFile('backend/services/auth/AuthService.php');
        $loginForm = $this->repoFile('backend/models/LoginForm.php');

        $this->assertStringContainsString('loginRateLimitEmailScope', $auth);
        $this->assertStringContainsString('auth.login.email_rate_limited', $auth);
        $this->assertStringContainsString('AuthService::loginRateLimitEmailScope', $loginForm);
    }

    public function testLoginLinkRateLimitFailsClosed(): void
    {
        $service = $this->repoFile('backend/services/students/StudentLoginLinkService.php');

        $warn = strpos($service, 'student_login_link_rate_limit_unavailable');
        $fail = strpos($service, "return \$this->failure('rate_limit_unavailable'");
        $this->assertGreaterThan(0, $warn);
        $this->assertGreaterThan($warn, $fail);

        $between = substr($service, $warn, $fail - $warn);
        $this->assertStringContainsString('Fail-closed', $between);
    }

    public function testPasswordResetEqualizesTimingForMissingAccounts(): void
    {
        $service = $this->repoFile('backend/services/auth/PasswordResetService.php');

        $this->assertStringContainsString('ENUMERATION_DUMMY_HASH', $service);
        $branch = strpos($service, 'if ($principal === null) {');
        $verify = strpos($service, 'password_verify(', $branch);
        $this->assertGreaterThan($branch, $verify);
        $this->assertLessThan($branch + 400, $verify);
    }

    public function testRuntimeConfigValidatorFailsClosedInProduction(): void
    {
        $validator = $this->repoFile('backend/components/RuntimeConfigValidator.php');

        $report = strpos($validator, 'private function report');
        $next = strpos($validator, 'private function assertHttpsUrl');
        $this->assertGreaterThan(0, $report);
        $this->assertGreaterThan($report, $next);

        $body = substr($validator, $report, $next - $report);
        $this->assertStringContainsString('throw new \RuntimeException', $body);
        $this->assertStringNotContainsString('error_log(', $body);
    }

    public function testLegacyChatMediaMapsOutsideWebroot(): void
    {
        $service = $this->repoFile('backend/services/media/MediaStorageService.php');

        $branch = strpos($service, "uploads/chat/') === 0) {");
        $this->assertGreaterThan(0, $branch);

        $body = substr($service, $branch, 400);
        $this->assertStringContainsString("Yii::getAlias('@runtime')", $body);
        $this->assertStringNotContainsString('@backend/web', $body);
    }

    public function testE2eSeedGuardsProductionAndRandomizesPassword(): void
    {
        $seed = $this->siblingFile('KiberOne/e2e/seed.php');

        $this->assertStringContainsString('E2E_SEED_ALLOW_PRODUCTION_DB', $seed);
        $this->assertStringContainsString('random_bytes(6)', $seed);
        $this->assertStringNotContainsString('E2ePass123!', $seed);

        $gitignore = $this->siblingFile('KiberOne/.gitignore');
        $this->assertStringContainsString('e2e/.fixtures.json', $gitignore);
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }

    private function siblingFile(string $path): string
    {
        $file = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}