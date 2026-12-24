<?php

namespace backend\tests\unit;

use backend\services\auth\PasswordGenerator;
use backend\services\auth\PasswordService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PasswordAndIntegrityTest extends TestCase
{
    public function testPasswordGeneratorProducesValidStrongPasswords(): void
    {
        $ambiguous = ['0', 'O', 'o', '1', 'l', 'I'];
        for ($i = 0; $i < 200; $i++) {
            $password = PasswordGenerator::generate();
            self::assertSame(12, strlen($password));
            self::assertMatchesRegularExpression('/[A-Za-z]/', $password);
            self::assertMatchesRegularExpression('/\d/', $password);
            self::assertTrue(PasswordGenerator::isValid($password));
            foreach ($ambiguous as $char) {
                self::assertStringNotContainsString($char, $password);
            }
        }

        $custom = PasswordGenerator::generate(16);
        self::assertSame(16, strlen($custom));
        self::assertTrue(PasswordGenerator::isValid($custom));
    }

    public function testPasswordGeneratorValidationRejectsWeakPasswords(): void
    {
        self::assertFalse(PasswordGenerator::isValid('short1'));
        self::assertFalse(PasswordGenerator::isValid('abcdefgh'));
        self::assertFalse(PasswordGenerator::isValid('12345678'));
        self::assertTrue(PasswordGenerator::isValid('Abcdef12'));
    }

    public function testPasswordGeneratorRejectsTooShortLength(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PasswordGenerator::generate(7);
    }

    public function testPlaceholderEmailDetection(): void
    {
        self::assertTrue(PasswordService::isPlaceholderEmail('student1@kiberone.local'));
        self::assertTrue(PasswordService::isPlaceholderEmail('  STUDENT@KIBERONE.LOCAL '));
        self::assertTrue(PasswordService::isPlaceholderEmail('someone@test.local'));
        self::assertTrue(PasswordService::isPlaceholderEmail(''));
        self::assertTrue(PasswordService::isPlaceholderEmail('   '));
        self::assertFalse(PasswordService::isPlaceholderEmail('user@example.com'));
        self::assertFalse(PasswordService::isPlaceholderEmail('admin@kiberone.ru'));
    }

    public function testTemporaryPasswordSkipsEmailForPlaceholderAndUsesGenerator(): void
    {
        $service = $this->repoFile('backend/services/auth/PasswordService.php');
        self::assertStringContainsString('PasswordGenerator::generate', $service);
        self::assertStringContainsString('self::isPlaceholderEmail($email)', $service);
        self::assertStringContainsString("'placeholderEmail' => \$placeholderEmail", $service);
        self::assertStringContainsString('Временный пароль создан, но письмо не отправлено', $service);
        self::assertStringContainsString('if (!$placeholderEmail && $email !== \'\')', $service);
    }

    public function testAdminControllersUseTempPasswordFlashAndIssueAction(): void
    {
        // Общие credential-действия (выдача временного пароля + flash) вынесены
        // в CredentialActionsTrait; контроллеры подключают его, не дублируя код.
        $trait = $this->repoFile('backend/controllers/trait/CredentialActionsTrait.php');
        self::assertStringContainsString('actionIssueTemporaryPassword($id): Response', $trait);
        self::assertStringContainsString('issueTemporaryPassword(', $trait);
        self::assertStringContainsString("setFlash('temp_password'", $trait);

        foreach ([
            'backend/controllers/UsersController.php',
            'backend/controllers/AdminsController.php',
            'backend/controllers/ParentsController.php',
        ] as $path) {
            $source = $this->repoFile($path);
            self::assertStringContainsString('use CredentialActionsTrait;', $source, "В $path нет подключения общего trait'а");
            self::assertStringNotContainsString('function actionIssueTemporaryPassword', $source, "Экшен выдачи не должен дублироваться в $path");
        }

        foreach ([
            'backend/controllers/UsersController.php',
            'backend/controllers/AdminsController.php',
        ] as $path) {
            $source = $this->repoFile($path);
            self::assertStringContainsString('PasswordGenerator::generate()', $source);
            self::assertStringContainsString("'method' => 'post'", $source);
            self::assertStringContainsString('Email-заглушка', $source);
            self::assertStringContainsString('must_change = 1', $source);
        }

        $layout = $this->repoFile('backend/views/layouts/_flash_stack.php');
        self::assertStringContainsString("getFlash('temp_password')", $layout);
        self::assertStringContainsString('Html::encode($tempPasswordValue)', $layout);
        self::assertStringContainsString('tempPasswordCopy', $layout);
        self::assertStringContainsString('kiberToastAnchor', $layout);
    }

    public function testMigrationAndBaselineEnforceIntegrity(): void
    {
        $migration = $this->repoFile('console/migrations/m261214_220000_harden_identity_and_settings_integrity.php');
        self::assertStringContainsString('uq_users_email_normalized', $migration);
        self::assertStringContainsString('idx_users_email_normalized', $migration);
        self::assertStringContainsString('JSON_TYPE', $migration);
        self::assertStringContainsString('CAST(:json AS JSON)', $migration);

        $baseline = $this->repoFile('console/schema/kiberone_baseline.sql');
        self::assertStringContainsString('UNIQUE KEY `uq_users_email_normalized` (`email_normalized`)', $baseline);
        self::assertStringNotContainsString('KEY `idx_users_email_normalized` (`email_normalized`)', $baseline);
    }

    public function testAccountSettingsNormalizesJsonObjectWrites(): void
    {
        $model = $this->repoFile('backend/models/AccountSettings.php');
        self::assertStringContainsString('public function beforeSave($insert)', $model);
        self::assertStringContainsString('normalizePayloadForStorage', $model);
        self::assertStringContainsString('array_is_list($value)', $model);
        self::assertStringContainsString('$this->payload_json = $encoded;', $model);
        self::assertStringContainsString('JSON_THROW_ON_ERROR', $model);
        self::assertStringContainsString("[['payload_json'], 'safe']", $model);
        self::assertStringContainsString('if (is_string($decoded)) {', $model);
    }

    public function testCredentialsConsoleCommandExistsWithoutPasswordLogging(): void
    {
        $command = $this->repoFile('console/controllers/CredentialsController.php');
        self::assertStringContainsString('actionGenerateStudents', $command);
        self::assertStringContainsString('PasswordGenerator::generate', $command);
        self::assertStringContainsString('ZipArchive', $command);
        self::assertStringContainsString('must_change', $command);
        self::assertStringContainsString('writeCsvFallback', $command);
        self::assertStringNotContainsString('stdout($password', $command);
        self::assertStringNotContainsString("stdout(\$row['password']", $command);
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
