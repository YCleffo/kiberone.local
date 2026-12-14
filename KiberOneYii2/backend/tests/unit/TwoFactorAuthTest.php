<?php

namespace backend\tests\unit;

use app\models\Admins;
use app\models\ApiSession;
use backend\services\auth\AuthService;
use backend\services\auth\TotpService;
use backend\services\auth\TwoFactorService;
use backend\services\auth\TwoFactorVerificationException;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\db\Transaction;
use yii\web\Application;

final class TwoFactorAuthTest extends TestCase
{
    private static ?\yii\base\Application $previousApplication = null;
    private ?Transaction $transaction = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$previousApplication = Yii::$app;

        $_SERVER['SCRIPT_FILENAME'] = $_SERVER['SCRIPT_FILENAME'] ?? __FILE__;
        $_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/index-test.php';
        $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $root = dirname(__DIR__, 3);
        $common = require $root . '/common/config/main.php';

        $config = array_replace_recursive($common, [
            'id' => 'two-factor-auth-test',
            'basePath' => $root . '/backend',
            'components' => [
                'db' => [
                    'class' => \yii\db\Connection::class,
                    'dsn' => 'sqlite::memory:',
                    'charset' => 'utf8',
                ],
                'request' => [
                    'class' => \yii\web\Request::class,
                    'cookieValidationKey' => 'two-factor-auth-test-cookie-key',
                    'scriptFile' => __FILE__,
                    'scriptUrl' => '/index-test.php',
                ],
                'response' => [
                    'class' => \yii\web\Response::class,
                ],
                'log' => [
                    'targets' => [],
                ],
                'user' => [
                    'class' => \yii\web\User::class,
                    'identityClass' => Admins::class,
                    'enableSession' => false,
                ],
            ],
        ]);

        new Application($config);
        self::createSchema();
    }

    public static function tearDownAfterClass(): void
    {
        Yii::$app = self::$previousApplication;
        self::$previousApplication = null;
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->transaction = Yii::$app->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->transaction !== null && $this->transaction->isActive) {
            $this->transaction->rollBack();
        }
        parent::tearDown();
    }

    public function testSetupConfirmRecoveryAndDisable(): void
    {
        $admin = $this->createAdmin('admin', 'SecretPassword123!');
        $service = new TwoFactorService();

        $statusBefore = $service->status($admin);
        self::assertFalse($statusBefore['enabled']);
        self::assertNull($statusBefore['enabledAt']);
        self::assertSame(0, $statusBefore['recoveryCodesRemaining']);

        $setup = $service->beginSetup($admin);
        self::assertTrue($setup['success'], json_encode($setup, JSON_UNESCAPED_UNICODE));
        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $setup['secret']);
        self::assertStringStartsWith('otpauth://totp/KiberOne:', $setup['otpauth_uri']);
        self::assertStringContainsString('secret=' . $setup['secret'], $setup['otpauth_uri']);

        $admin->refresh();
        self::assertSame(0, (int)$admin->totp_enabled);
        self::assertStringStartsWith('v1:', (string)$admin->totp_secret);
        self::assertNotSame($setup['secret'], $admin->totp_secret);
        self::assertSame($setup['secret'], $service->decryptSecret((string)$admin->totp_secret));

        $validCode = TotpService::generateCode($setup['secret'], time());
        $wrongCode = $this->wrongCode($setup['secret']);
        $badConfirm = $service->confirmSetup($admin, $wrongCode);
        self::assertFalse($badConfirm['success']);
        self::assertSame('invalid_two_factor_code', $badConfirm['code']);

        $confirm = $service->confirmSetup($admin, $validCode);
        self::assertTrue($confirm['success'], json_encode($confirm, JSON_UNESCAPED_UNICODE));
        self::assertCount(8, $confirm['recovery_codes']);

        $admin->refresh();
        self::assertSame(1, (int)$admin->totp_enabled);
        self::assertNotEmpty($admin->totp_enabled_at);
        self::assertStringNotContainsString($confirm['recovery_codes'][0], (string)$admin->totp_recovery_codes);

        $statusEnabled = $service->status($admin);
        self::assertTrue($statusEnabled['enabled']);
        self::assertNotEmpty($statusEnabled['enabledAt']);
        self::assertSame(8, $statusEnabled['recoveryCodesRemaining']);
        self::assertArrayNotHasKey('secret', $statusEnabled);

        $totpVerification = $service->verifySecondFactor($admin, $validCode);
        self::assertTrue($totpVerification['success']);
        self::assertSame('totp', $totpVerification['method']);

        $recoveryCode = $confirm['recovery_codes'][0];
        $recoveryVerification = $service->verifySecondFactor($admin, $recoveryCode);
        self::assertTrue($recoveryVerification['success']);
        self::assertSame('recovery', $recoveryVerification['method']);
        $admin->refresh();
        self::assertSame(7, $service->status($admin)['recoveryCodesRemaining']);
        self::assertFalse($service->verifySecondFactor($admin, $recoveryCode)['success']);

        $badDisable = $service->disable($admin, 'WrongPassword1!', $validCode);
        self::assertFalse($badDisable['success']);
        self::assertSame('invalid_password', $badDisable['code']);

        $disable = $service->disable($admin, 'SecretPassword123!', $validCode);
        self::assertTrue($disable['success'], json_encode($disable, JSON_UNESCAPED_UNICODE));
        self::assertFalse($disable['enabled']);

        $admin->refresh();
        self::assertSame(0, (int)$admin->totp_enabled);
        self::assertNull($admin->totp_secret);
        self::assertNull($admin->totp_recovery_codes);
        self::assertNull($admin->totp_enabled_at);
        self::assertFalse($service->status($admin)['enabled']);
    }

    public function testLoginRequiresSecondFactorChallengeWithoutIssuingSession(): void
    {
        $password = 'SecretPassword123!';
        $admin = $this->createAdmin('admin', $password);
        $twoFactor = new TwoFactorService();
        $setup = $twoFactor->beginSetup($admin);
        self::assertTrue($setup['success']);
        $confirm = $twoFactor->confirmSetup($admin, TotpService::generateCode($setup['secret'], time()));
        self::assertTrue($confirm['success']);
        $recoveryCodes = $confirm['recovery_codes'];

        $auth = new AuthService();
        $firstStage = $auth->login($admin->email, $password, 'staff');
        self::assertIsArray($firstStage);
        self::assertTrue($firstStage['two_factor_required'] ?? false);
        self::assertNotEmpty($firstStage['challenge_token'] ?? null);
        self::assertArrayNotHasKey('token', $firstStage);
        self::assertSame(300, $firstStage['expires_in'] ?? null);
        self::assertSame(0, (int)ApiSession::find()->where(['actor_id' => (int)$admin->id, 'actor_type' => 'staff'])->count());

        $challengeToken = (string)$firstStage['challenge_token'];
        $wrongCode = $this->wrongCode($setup['secret']);
        try {
            $auth->loginWithChallenge($challengeToken, $wrongCode);
            self::fail('Wrong 2FA code must be rejected.');
        } catch (TwoFactorVerificationException $exception) {
            self::assertStringContainsString('Неверный код', $exception->getMessage());
        }
        self::assertSame(0, (int)ApiSession::find()->where(['actor_id' => (int)$admin->id, 'actor_type' => 'staff'])->count());

        $validCode = TotpService::generateCode($setup['secret'], time());
        $secondStage = $auth->loginWithChallenge($challengeToken, $validCode);
        self::assertIsArray($secondStage);
        self::assertSame('Bearer', $secondStage['token_type'] ?? null);
        self::assertNotEmpty($secondStage['token'] ?? null);
        self::assertSame((int)$admin->id, (int)($secondStage['account']['id'] ?? 0));
        self::assertSame(1, (int)ApiSession::find()->where(['actor_id' => (int)$admin->id, 'actor_type' => 'staff'])->count());

        $replay = $auth->loginWithChallenge($challengeToken, TotpService::generateCode($setup['secret'], time()));
        self::assertNull($replay);
        self::assertSame(1, (int)ApiSession::find()->where(['actor_id' => (int)$admin->id, 'actor_type' => 'staff'])->count());

        $direct = $auth->login($admin->email, $password, 'staff', null, null, [], $validCode);
        self::assertIsArray($direct);
        self::assertArrayNotHasKey('two_factor_required', $direct);
        self::assertNotEmpty($direct['token'] ?? null);

        $recoveryChallenge = $auth->login($admin->email, $password, 'staff');
        self::assertTrue($recoveryChallenge['two_factor_required'] ?? false);
        $recoveryLogin = $auth->loginWithChallenge((string)$recoveryChallenge['challenge_token'], $recoveryCodes[0]);
        self::assertIsArray($recoveryLogin);
        self::assertNotEmpty($recoveryLogin['token'] ?? null);
        $admin->refresh();
        self::assertSame(7, $twoFactor->status($admin)['recoveryCodesRemaining']);

        $recoveryReuseChallenge = $auth->login($admin->email, $password, 'staff');
        try {
            $auth->loginWithChallenge((string)$recoveryReuseChallenge['challenge_token'], $recoveryCodes[0]);
            self::fail('Consumed recovery code must be rejected.');
        } catch (TwoFactorVerificationException $exception) {
            self::assertStringContainsString('Неверный код', $exception->getMessage());
        }

        $unknown = $auth->login('unknown_' . bin2hex(random_bytes(4)) . '@test.local', $password, 'staff', null, null, [], $validCode);
        self::assertNull($unknown);
    }

    public function testAdminsWithoutTwoFactorKeepLegacyLoginFlow(): void
    {
        $admin = $this->createAdmin('tutor', 'SecretPassword123!');
        $result = (new AuthService())->login($admin->email, 'SecretPassword123!', 'staff');

        self::assertIsArray($result);
        self::assertArrayNotHasKey('two_factor_required', $result);
        self::assertNotEmpty($result['token'] ?? null);
    }

    private function wrongCode(string $secret): string
    {
        $now = time();
        $valid = [];
        foreach ([-30, 0, 30] as $offset) {
            $valid[] = TotpService::generateCode($secret, $now + $offset);
        }
        foreach (['000000', '111111', '222222', '333333', '444444', '555555', '666666', '777777', '888888', '999999'] as $candidate) {
            if (!in_array($candidate, $valid, true)) {
                return $candidate;
            }
        }

        return '123123';
    }

    private function createAdmin(string $role, string $password): Admins
    {
        $email = $role . '_' . bin2hex(random_bytes(5)) . '@test.local';
        $admin = new Admins([
            'email' => $email,
            'email_normalized' => $email,
            'first_name' => 'Two',
            'last_name' => 'Factor',
            'role' => $role,
            'password' => Yii::$app->security->generatePasswordHash($password),
        ]);
        self::assertTrue($admin->save(false), json_encode($admin->getErrors()));

        return $admin;
    }

    private static function createSchema(): void
    {
        Yii::$app->db->createCommand("
            CREATE TABLE admins (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT,
                email_normalized TEXT,
                first_name TEXT,
                last_name TEXT,
                password TEXT,
                role TEXT,
                birthdate TEXT,
                last_visit TEXT,
                online INTEGER DEFAULT 0,
                avatar TEXT,
                settings TEXT NULL,
                settings_backend TEXT NULL,
                must_change INTEGER NOT NULL DEFAULT 0,
                totp_secret TEXT NULL,
                totp_enabled INTEGER NOT NULL DEFAULT 0,
                totp_recovery_codes TEXT NULL,
                totp_enabled_at TEXT NULL
            );

            CREATE TABLE api_session (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                actor_type TEXT NOT NULL,
                actor_id INTEGER NOT NULL,
                token_hash TEXT NOT NULL UNIQUE,
                created_at TEXT NOT NULL,
                last_used_at TEXT NULL,
                expires_at TEXT NOT NULL,
                revoked_at TEXT NULL,
                user_agent TEXT NULL,
                user_agent_hash TEXT NULL,
                device_snapshot_json TEXT NULL,
                ip_address TEXT NULL,
                ip_hash TEXT NULL
            );

            CREATE TABLE rate_limit_bucket (
                bucket_key TEXT PRIMARY KEY,
                bucket_name TEXT NOT NULL,
                window_started_at TEXT NOT NULL,
                expires_at TEXT NOT NULL,
                hits INTEGER NOT NULL DEFAULT 0,
                version INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NULL,
                updated_at TEXT NULL
            );

            CREATE TABLE account_settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                actor_type TEXT NOT NULL,
                actor_id INTEGER NOT NULL,
                scope TEXT NOT NULL,
                schema_version INTEGER NOT NULL DEFAULT 1,
                version INTEGER NOT NULL DEFAULT 1,
                payload_json TEXT NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                updated_by_type TEXT NULL,
                updated_by_id INTEGER NULL
            );
        ")->execute();
    }
}
