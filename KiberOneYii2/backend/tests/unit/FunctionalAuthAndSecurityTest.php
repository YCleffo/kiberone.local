<?php

namespace backend\tests\unit;

use app\models\ApiSession;
use app\models\LoginForm;
use backend\components\auth\AdminWebUser;
use backend\controllers\DatabaseController;
use backend\controllers\MigrationsController;
use backend\policies\AdminPanelAccessPolicy;
use backend\services\auth\AuthService;
use backend\services\auth\TotpService;
use backend\services\auth\TwoFactorService;
use backend\services\security\RateLimitService;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\TooManyRequestsHttpException;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class FunctionalAuthAndSecurityTest extends TestCase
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

    public function testStaffLoginCreatesSessionAndRejectsWrongCredentials(): void
    {
        $password = 'CorrectHorse123!';
        $admin = $this->createAdmin('admin', $password);
        $service = new AuthService();

        $result = $service->login(
            $admin->email,
            $password,
            'staff',
            'FunctionalAuthTest/1.0',
            '127.0.0.10'
        );

        self::assertIsArray($result);
        self::assertSame('Bearer', $result['token_type'] ?? null);
        self::assertNotEmpty($result['token'] ?? null);
        self::assertSame((int)$admin->id, (int)($result['account']['id'] ?? 0));
        self::assertSame('staff', $result['account']['actor_type'] ?? null);

        $session = ApiSession::findOne(['token_hash' => hash('sha256', (string)$result['token'])]);
        self::assertNotNull($session);
        self::assertSame('staff', $session->actor_type);
        self::assertSame((int)$admin->id, (int)$session->actor_id);
        self::assertNull($session->revoked_at);
        self::assertGreaterThan(date('Y-m-d H:i:s'), (string)$session->expires_at);

        self::assertNull($service->login(
            $admin->email,
            'WrongPassword123!',
            'staff',
            'FunctionalAuthTest/1.0',
            '127.0.0.10'
        ));

        self::assertNull($service->login(
            $admin->email,
            $password,
            'student',
            'FunctionalAuthTest/1.0',
            '127.0.0.10'
        ));
    }

    public function testLoginRateLimitBlocksAfterConfiguredAttempts(): void
    {
        $password = 'CorrectHorse123!';
        $admin = $this->createAdmin('admin', $password);
        $previousEnv = $this->setEnvValues([
            'AUTH_LOGIN_RATE_LIMIT_ATTEMPTS' => '3',
            'AUTH_LOGIN_RATE_LIMIT_WINDOW_SECONDS' => '300',
        ]);

        try {
            $service = new AuthService();
            $userAgent = 'FunctionalRateLimit/' . bin2hex(random_bytes(4));
            $ipAddress = '127.0.0.' . random_int(20, 220);

            for ($attempt = 1; $attempt <= 3; $attempt++) {
                self::assertNull($service->login(
                    $admin->email,
                    'WrongPassword' . $attempt,
                    'staff',
                    $userAgent,
                    $ipAddress
                ));
            }

            $this->expectException(TooManyRequestsHttpException::class);
            $service->login($admin->email, $password, 'staff', $userAgent, $ipAddress);
        } finally {
            $this->restoreEnvValues($previousEnv);
        }
    }

    public function testRateLimitBucketsTrackHitsAndReset(): void
    {
        $service = new RateLimitService();
        $bucket = 'functional.rate_limit.' . bin2hex(random_bytes(4));
        $scope = 'scope-' . bin2hex(random_bytes(4));

        $first = $service->attempt($bucket, $scope, 2, 120);
        self::assertTrue($first['allowed']);
        self::assertSame(1, $first['hits']);

        $second = $service->attempt($bucket, $scope, 2, 120);
        self::assertTrue($second['allowed']);
        self::assertSame(2, $second['hits']);

        $blocked = $service->attempt($bucket, $scope, 2, 120);
        self::assertFalse($blocked['allowed']);
        self::assertSame(2, $blocked['hits']);
        self::assertSame(2, $service->currentHits($bucket, $scope, 120));

        self::assertSame(1, $service->reset($bucket, $scope, 120));
        self::assertSame(0, $service->currentHits($bucket, $scope, 120));
    }

    public function testOrdinaryAdminCannotReachRawDatabaseOrMigrations(): void
    {
        $admin = $this->createAdmin('admin');
        $super = $this->createAdmin('admin');
        $previousEnv = $this->setEnvValues([
            'KIBERONE_SUPERADMIN_IDS' => (string)$super->id,
            'KIBERONE_SUPERADMIN_EMAILS' => '',
        ]);
        try {
            Yii::$app->user->setIdentity($admin);
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $policy = new AdminPanelAccessPolicy();
            $cases = [
                'database' => [DatabaseController::class, ['index', 'rows', 'view', 'structure', 'create', 'update', 'delete', 'delete-multiple', 'export']],
                'migrations' => [MigrationsController::class, ['index', 'apply', 'rollback']],
            ];
            foreach ($cases as $controllerId => [$class, $actions]) {
                foreach ($actions as $action) {
                    self::assertFalse($policy->isRouteAllowed($admin, $controllerId, $action));
                    self::assertTrue($policy->isRouteAllowed($super, $controllerId, $action));
                    try {
                        (new $class($controllerId, Yii::$app))->runAction($action);
                        self::fail($controllerId . '/' . $action . ' must be forbidden for an ordinary admin.');
                    } catch (ForbiddenHttpException $exception) {
                        self::assertSame(403, $exception->statusCode);
                    }
                }
            }
            self::assertTrue($policy->isRouteAllowed($admin, 'users', 'index'));
        } finally {
            $this->restoreEnvValues($previousEnv);
        }
    }

    public function testWebLoginRequiresTwoFactorAndSharesTheRateLimitWithApi(): void
    {
        $previousSession = Yii::$app->get('session');
        Yii::$app->set('session', $this->memorySession());
        $password = 'CorrectHorse123!';
        $admin = $this->createAdmin('admin', $password);
        $twoFactor = new TwoFactorService();
        $setup = $twoFactor->beginSetup($admin);
        self::assertTrue($setup['success']);
        $code = TotpService::generateCode($setup['secret'], time());
        self::assertTrue($twoFactor->confirmSetup($admin, $code)['success']);

        $previousEnv = [];
        try {
            $unprotected = $this->createAdmin('admin', $password);
            $plainLogin = new LoginForm(['email' => $unprotected->email, 'password' => $password]);
            self::assertTrue($plainLogin->login());
            self::assertNull($plainLogin->getPendingChallengeId());
            Yii::$app->user->setIdentity(null);

            $wrongPassword = new LoginForm(['email' => $admin->email, 'password' => 'invalid']);
            self::assertFalse($wrongPassword->login());
            self::assertNull($wrongPassword->getPendingChallengeId());

            $form = new LoginForm(['email' => $admin->email, 'password' => $password]);
            self::assertFalse($form->login());
            self::assertNotNull($challenge = $form->getPendingChallengeId());
            self::assertTrue(Yii::$app->user->isGuest);

            $invalidCode = new LoginForm(['scenario' => LoginForm::SCENARIO_TWO_FACTOR, 'challengeId' => $challenge, 'twoFactorCode' => 'not-a-code']);
            self::assertFalse($invalidCode->login());
            self::assertSame($challenge, $invalidCode->getPendingChallengeId());
            self::assertTrue(Yii::$app->user->isGuest);

            $form = new LoginForm(['scenario' => LoginForm::SCENARIO_TWO_FACTOR, 'challengeId' => $challenge, 'twoFactorCode' => $code]);
            self::assertTrue($form->login());
            self::assertSame((int)$admin->id, (int)Yii::$app->user->id);
            self::assertNull($form->getPendingChallengeId());
            Yii::$app->user->setIdentity(null);
            self::assertFalse($form->login());
            self::assertTrue(Yii::$app->user->isGuest);

            $previousEnv = $this->setEnvValues(['AUTH_LOGIN_RATE_LIMIT_ATTEMPTS' => '2']);
            $api = new AuthService();
            $ip = Yii::$app->request->userIP;
            self::assertNull($api->login($admin->email, 'wrong1', 'auto', 'Agent-A', $ip));
            self::assertNull($api->login($admin->email, 'wrong2', 'staff', 'Agent-B', $ip));
            $form = new LoginForm(['email' => $admin->email, 'password' => $password]);
            self::assertFalse($form->login());
            self::assertTrue($form->hasErrors('password'));
            $this->expectException(TooManyRequestsHttpException::class);
            $api->login($admin->email, $password, 'staff', 'Agent-C', $ip, [], $code);
        } finally {
            $this->restoreEnvValues($previousEnv);
            Yii::$app->set('session', $previousSession);
        }
    }

    public function testWebSecondFactorChallengeExpiresAndIsInvalidatedByAccountChanges(): void
    {
        $previousSession = Yii::$app->get('session');
        Yii::$app->set('session', $this->memorySession());
        try {
            $password = 'CorrectHorse123!';
            $admin = $this->createAdmin('admin', $password);
            $twoFactor = new TwoFactorService();
            $setup = $twoFactor->beginSetup($admin);
            $code = TotpService::generateCode($setup['secret'], time());
            $confirmed = $twoFactor->confirmSetup($admin, $code);
            self::assertTrue($confirmed['success']);

            $login = new LoginForm(['email' => $admin->email, 'password' => $password]);
            self::assertFalse($login->login());
            $challenge = $login->getPendingChallengeId();
            $stored = Yii::$app->session->get(LoginForm::CHALLENGE_SESSION_KEY);
            $stored['expiresAt'] = time() - 1;
            Yii::$app->session->set(LoginForm::CHALLENGE_SESSION_KEY, $stored);
            $verify = new LoginForm(['scenario' => LoginForm::SCENARIO_TWO_FACTOR, 'challengeId' => $challenge, 'twoFactorCode' => $code]);
            self::assertFalse($verify->login());
            self::assertNull($verify->getPendingChallengeId());
            self::assertTrue(Yii::$app->user->isGuest);

            self::assertFalse($login->login());
            $challenge = $login->getPendingChallengeId();
            $login->cancelTwoFactor();
            $verify = new LoginForm(['scenario' => LoginForm::SCENARIO_TWO_FACTOR, 'challengeId' => $challenge, 'twoFactorCode' => $code]);
            self::assertFalse($verify->login());

            self::assertFalse($login->login());
            $challenge = $login->getPendingChallengeId();
            $verify = new LoginForm(['scenario' => LoginForm::SCENARIO_TWO_FACTOR, 'challengeId' => $challenge, 'twoFactorCode' => $confirmed['recovery_codes'][0]]);
            self::assertTrue($verify->login());
            Yii::$app->user->setIdentity(null);
            $admin->refresh();
            self::assertCount(count($confirmed['recovery_codes']) - 1, $twoFactor->recoveryCodeHashes($admin));

            self::assertFalse($login->login());
            $challenge = $login->getPendingChallengeId();
            $admin->password = Yii::$app->security->generatePasswordHash('NewPassword123!');
            self::assertTrue($admin->save(false, ['password']));
            $verify = new LoginForm(['scenario' => LoginForm::SCENARIO_TWO_FACTOR, 'challengeId' => $challenge, 'twoFactorCode' => $code]);
            self::assertFalse($verify->login());
            self::assertNull($verify->getPendingChallengeId());
            self::assertTrue(Yii::$app->user->isGuest);
        } finally {
            Yii::$app->set('session', $previousSession);
        }
    }

    public function testAdminAuthenticationKeyChangesWithPasswordAndTwoFactorState(): void
    {
        $admin = $this->createAdmin('admin');
        $previous = $admin->getAuthKey();
        self::assertTrue($admin->validateAuthKey($previous));
        self::assertFalse($admin->validateAuthKey(null));
        $admin->password = Yii::$app->security->generatePasswordHash('Changed123!');
        self::assertFalse($admin->validateAuthKey($previous));
        $new = $admin->getAuthKey();
        $admin->setAttribute('totp_enabled', 1);
        self::assertFalse($admin->validateAuthKey($new));
    }

    public function testLegacyWebSessionWithoutAuthKeyIsRejected(): void
    {
        $admin = $this->createAdmin('admin');
        $previousSession = Yii::$app->has('session') ? Yii::$app->get('session') : null;
        $session = $this->memorySession();
        Yii::$app->set('session', $session);
        try {
            $user = new AdminWebUser(['identityClass' => \app\models\Admins::class]);
            $session->set($user->idParam, $admin->id);
            self::assertTrue($user->isGuest);
            self::assertNull($session->get($user->idParam));

            $user = new AdminWebUser(['identityClass' => \app\models\Admins::class]);
            $session->set($user->idParam, $admin->id);
            $session->set($user->authKeyParam, $admin->getAuthKey());
            self::assertSame((int)$admin->id, (int)$user->id);
        } finally {
            Yii::$app->set('session', $previousSession);
        }
    }

    private function memorySession(): \yii\web\Session
    {
        return new class extends \yii\web\Session {
            private array $data = [];
            public function open() {}
            public function getIsActive() { return true; }
            public function getHasSessionId() { return true; }
            public function regenerateID($deleteOldSession = false) {}
            public function get($key, $defaultValue = null) { return $this->data[$key] ?? $defaultValue; }
            public function set($key, $value) { $this->data[$key] = $value; }
            public function remove($key) { unset($this->data[$key]); }
        };
    }

    public function testConcurrentRateLimitAttemptsCannotExceedQuota(): void
    {
        $root = dirname(__DIR__, 3);
        $scope = 'concurrent-' . bin2hex(random_bytes(6));
        $bucket = 'functional.rate_limit.concurrent';
        $startAt = microtime(true) + 2.0;
        $script = <<<'PHP'
$root = $argv[1];
require $root . '/vendor/autoload.php';
require $root . '/vendor/yiisoft/yii2/Yii.php';
Yii::setAlias('@app', $root . '/backend');
Yii::setAlias('@backend', $root . '/backend');
$config = require $root . '/common/config/main-local.php';
new yii\console\Application(['id' => 'rate-limit-worker', 'basePath' => $root . '/backend', 'components' => ['db' => $config['components']['db']]]);
while (microtime(true) < (float)$argv[4]) { usleep(1000); }
$result = (new backend\services\security\RateLimitService())->attempt($argv[2], $argv[3], 4, 3600);
echo ($result['allowed'] ? '1' : '0') . '|' . (string)Yii::$app->db->createCommand('SELECT DATABASE()')->queryScalar();
PHP;
        $workers = [];
        try {
            for ($i = 0; $i < 12; $i++) {
                $process = proc_open([PHP_BINARY, '-r', $script, '--', $root, $bucket, $scope, (string)$startAt],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                self::assertIsResource($process);
                fclose($pipes[0]);
                $workers[] = [$process, $pipes[1], $pipes[2]];
            }
            $allowed = 0;
            $outputs = [];
            foreach ($workers as [$process, $stdout, $stderr]) {
                $result = stream_get_contents($stdout);
                fclose($stdout);
                $errors = stream_get_contents($stderr);
                fclose($stderr);
                self::assertSame(0, proc_close($process), $errors);
                self::assertMatchesRegularExpression('/^[01]\|/', $result);
                [$flag] = explode('|', $result);
                $outputs[] = $result;
                $allowed += (int)$flag;
            }
            $diagnostic = 'db=' . (string)Yii::$app->db->createCommand('SELECT DATABASE()')->queryScalar()
                . ' outputs=' . implode(',', $outputs);
            self::assertSame(4, $allowed, $diagnostic);
            // Воркеры пишут вне транзакции теста: при REPEATABLE READ снапшот теста
            // не видит их коммитов, поэтому проверяем строку лимита отдельным PDO-соединением.
            $dbConfig = Yii::$app->db;
            $fresh = new \PDO($dbConfig->dsn, $dbConfig->username, $dbConfig->password);
            $windowStart = (int)(floor(time() / 3600) * 3600);
            $bucketKey = hash('sha256', implode('|', [$bucket, $scope, $windowStart]));
            $statement = $fresh->prepare('SELECT hits FROM rate_limit_bucket WHERE bucket_key = ?');
            $statement->execute([$bucketKey]);
            $storedHits = $statement->fetchColumn();
            self::assertSame(4, $storedHits === false ? -1 : (int)$storedHits, $diagnostic . ' stored=' . var_export($storedHits, true));
        } finally {
            foreach ($workers as [$process, $stdout, $stderr]) {
                if (is_resource($stdout)) fclose($stdout);
                if (is_resource($stderr)) fclose($stderr);
                if (is_resource($process)) {
                    proc_terminate($process);
                    proc_close($process);
                }
            }
        }
    }
}
