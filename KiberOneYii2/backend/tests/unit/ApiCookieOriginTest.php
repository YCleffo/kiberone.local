<?php

namespace backend\tests\unit;

use app\models\ApiSession;
use backend\controllers\api\v1\AuthController;
use backend\controllers\api\v1\SettingsController;
use backend\services\auth\SessionService;
use backend\services\settings\SettingsService;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\web\Request;
use yii\web\Response;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class ApiCookieOriginTest extends TestCase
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

    public function testCookieMutationRequiresExactTrustedOriginOrReferer(): void
    {
        $env = $this->setEnvValues(['API_ALLOWED_ORIGINS' => 'https://school.example.test']);
        try {
            $student = $this->createStudent('cookie-csrf');
            $token = (new SessionService())->create('student', (int)$student->id)['plainToken'];
            $settings = new SettingsService();
            $blocked = [
                [],
                ['Origin' => 'null'],
                ['Origin' => 'https://school.example.test.attacker.invalid'],
                ['Referer' => 'https://school.example.test.attacker.invalid/page'],
                ['Origin' => 'https://attacker.invalid', 'Referer' => 'https://school.example.test/page'],
                ['Origin' => 'http://school.example.test'],
                ['Origin' => 'https://school.example.test:8443'],
            ];
            foreach ($blocked as $headers) {
                $response = $this->dispatch(SettingsController::class, 'save', $headers, ['settings' => ['uiRadius' => 17]], $token);
                self::assertSame(403, $response['status']);
                self::assertSame('csrf_origin_denied', $response['body']['error']['code']);
                self::assertSame([], $settings->load('student', (int)$student->id, 'webapp'));
            }

            $allowed = [
                ['Origin' => 'https://api.example.test'],
                ['Origin' => 'https://school.example.test:443'],
                ['Referer' => 'https://school.example.test/settings?tab=general'],
                ['Referer' => 'https://api.example.test/settings'],
                ['Authorization' => 'Bearer ' . $token],
            ];
            foreach ($allowed as $index => $headers) {
                $radius = 10 + $index;
                $response = $this->dispatch(SettingsController::class, 'save', $headers, ['settings' => ['uiRadius' => $radius]], $token);
                self::assertSame(200, $response['status']);
                self::assertTrue($response['body']['success']);
                self::assertSame($radius, $settings->load('student', (int)$student->id, 'webapp')['uiRadius']);
            }
            $response = $this->dispatch(SettingsController::class, 'view', [], [], $token, 'GET');
            self::assertSame(200, $response['status']);
            self::assertSame(14, $response['body']['data']['settings']['uiRadius']);
        } finally {
            $this->restoreEnvValues($env);
        }
    }

    public function testLoginOnlyWritesBrowserCookieForTrustedOrigins(): void
    {
        $env = $this->setEnvValues(['API_ALLOWED_ORIGINS' => 'https://school.example.test']);
        $previousParams = Yii::$app->params;
        Yii::$app->params['api.sessionReturnBearer'] = false;
        try {
            $student = $this->createStudent('login-csrf', 'CorrectHorse123!');
            $credentials = ['email' => $student->email, 'password' => 'CorrectHorse123!', 'account_type' => 'student'];

            foreach ([[], ['Origin' => 'https://attacker.invalid'], ['Origin' => 'null']] as $headers) {
                $response = $this->dispatch(AuthController::class, 'login', $headers, $credentials);
                self::assertSame(403, $response['status']);
                self::assertSame('csrf_origin_denied', $response['body']['error']['code']);
                self::assertNull($response['cookie']);
            }
            self::assertSame(0, (int)ApiSession::find()->where(['actor_type' => 'student', 'actor_id' => $student->id])->count());

            $response = $this->dispatch(AuthController::class, 'login', ['Origin' => 'https://school.example.test'], $credentials);
            self::assertSame(200, $response['status']);
            self::assertNotNull($response['cookie']);
            self::assertSame('cookie', $response['body']['data']['auth_transport']);
            self::assertArrayNotHasKey('token', $response['body']['data']);

            Yii::$app->params['api.sessionReturnBearer'] = true;
            $response = $this->dispatch(AuthController::class, 'login', [], $credentials);
            self::assertSame(200, $response['status']);
            self::assertNull($response['cookie']);
            self::assertSame('bearer', $response['body']['data']['auth_transport']);
            self::assertNotEmpty($response['body']['data']['token']);
            $response = $this->dispatch(AuthController::class, 'link-login', ['Origin' => 'https://attacker.invalid'], ['token' => str_repeat('a', 64)]);
            self::assertSame(403, $response['status']);
            self::assertSame('csrf_origin_denied', $response['body']['error']['code']);
        } finally {
            Yii::$app->params = $previousParams;
            $this->restoreEnvValues($env);
        }
    }

    private function dispatch(string $controller, string $action, array $headers, array $body, ?string $cookieToken = null, string $method = 'POST'): array
    {
        $priorRequest = Yii::$app->request;
        $priorResponse = Yii::$app->response;
        $priorCookies = $_COOKIE;
        $priorMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $request = new Request([
            'cookieValidationKey' => 'synthetic-cookie-csrf-test-key',
            'hostInfo' => 'https://api.example.test',
            'scriptFile' => __FILE__,
            'scriptUrl' => '/index.php',
        ]);
        $response = new Response();
        Yii::$app->set('request', $request);
        Yii::$app->set('response', $response);
        Yii::$app->apiAuthContext->set(null);
        $_SERVER['REQUEST_METHOD'] = $method;
        $_COOKIE = [];
        $cookieName = Yii::$app->params['api.sessionCookieName'] ?? 'kiberone_api_session';
        if ($cookieToken !== null) {
            $_COOKIE[$cookieName] = Yii::$app->security->hashData(serialize([$cookieName, $cookieToken]), $request->cookieValidationKey);
        }
        foreach (['Origin', 'Referer', 'Authorization'] as $name) {
            $request->headers->remove($name);
        }
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }
        $request->setBodyParams($body);
        try {
            $result = (new $controller('csrf-test', Yii::$app))->runAction($action);
            return ['status' => $response->statusCode, 'body' => $response->data ?? $result, 'cookie' => $response->cookies->get($cookieName)];
        } finally {
            Yii::$app->apiAuthContext->set(null);
            Yii::$app->set('request', $priorRequest);
            Yii::$app->set('response', $priorResponse);
            $_COOKIE = $priorCookies;
            $_SERVER['REQUEST_METHOD'] = $priorMethod;
        }
    }
}
