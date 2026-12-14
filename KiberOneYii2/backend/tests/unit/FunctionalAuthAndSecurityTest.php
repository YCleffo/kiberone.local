<?php

namespace backend\tests\unit;

use app\models\ApiSession;
use backend\services\auth\AuthService;
use backend\services\security\RateLimitService;
use PHPUnit\Framework\TestCase;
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
}
