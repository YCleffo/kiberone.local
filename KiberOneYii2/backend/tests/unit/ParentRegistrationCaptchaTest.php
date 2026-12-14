<?php

namespace backend\tests\unit;

use backend\services\security\CaptchaService;
use PHPUnit\Framework\TestCase;

final class ParentRegistrationCaptchaTest extends TestCase
{
    private array $envBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['EMAIL_CHANGE_HMAC_KEY', 'AUDIT_HMAC_KEY', 'API_SESSION_HMAC_KEY', 'COOKIE_VALIDATION_KEY'] as $key) {
            $this->envBackup[$key] = getenv($key);
        }
        if (
            trim((string)getenv('EMAIL_CHANGE_HMAC_KEY')) === ''
            && trim((string)getenv('AUDIT_HMAC_KEY')) === ''
            && trim((string)getenv('API_SESSION_HMAC_KEY')) === ''
            && trim((string)getenv('COOKIE_VALIDATION_KEY')) === ''
        ) {
            putenv('EMAIL_CHANGE_HMAC_KEY=unit-test-captcha-signing-key');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->envBackup as $key => $value) {
            if ($value === false) {
                putenv($key);
            } else {
                putenv($key . '=' . $value);
            }
        }
        parent::tearDown();
    }

    public function testIssueReturnsSignedArithmeticChallengeWithoutPlaintextAnswer(): void
    {
        $issued = (new CaptchaService())->issue();

        self::assertArrayHasKey('captcha_token', $issued);
        self::assertArrayHasKey('question', $issued);
        self::assertArrayHasKey('expires_in', $issued);
        self::assertArrayHasKey('expires_at', $issued);
        self::assertSame(600, $issued['expires_in']);
        self::assertIsString($issued['captcha_token']);
        self::assertStringContainsString('.', $issued['captcha_token']);
        self::assertStringContainsString('Сколько будет', $issued['question']);
        self::assertMatchesRegularExpression('/Сколько будет \d+ [+-] \d+\?/u', $issued['question']);

        $payload = self::decodePayload($issued['captcha_token']);
        self::assertArrayHasKey('ah', $payload);
        self::assertArrayHasKey('exp', $payload);
        self::assertArrayHasKey('iat', $payload);
        self::assertArrayHasKey('nonce', $payload);
        self::assertArrayNotHasKey('answer', $payload);
        self::assertSame(600, (int)$payload['exp'] - (int)$payload['iat']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string)$payload['ah']);
    }

    public function testVerifyAcceptsCorrectAnswerWithTrimmedInput(): void
    {
        $service = new CaptchaService();
        $issued = $service->issue();
        $answer = self::solveQuestion($issued['question']);

        $result = $service->verify($issued['captcha_token'], ' ' . $answer . ' ');

        self::assertSame(['ok' => true], $result);
    }

    public function testVerifyRejectsWrongAnswer(): void
    {
        $service = new CaptchaService();
        $issued = $service->issue();
        $answer = self::solveQuestion($issued['question']);

        $result = $service->verify($issued['captcha_token'], (string)($answer + 1));

        self::assertFalse($result['ok']);
        self::assertSame('invalid_captcha', $result['code']);
        self::assertNotSame('', $result['message']);
    }

    public function testVerifyRejectsEmptyAndNonIntegerAnswers(): void
    {
        $service = new CaptchaService();
        $issued = $service->issue();

        foreach (['', '   ', 'abc', '1.5'] as $invalid) {
            $result = $service->verify($issued['captcha_token'], $invalid);
            self::assertFalse($result['ok']);
            self::assertSame('invalid_captcha', $result['code']);
        }
    }

    public function testVerifyRejectsExpiredToken(): void
    {
        $service = new CaptchaService(0);
        $issued = $service->issue();
        $answer = self::solveQuestion($issued['question']);

        $result = $service->verify($issued['captcha_token'], (string)$answer);

        self::assertFalse($result['ok']);
        self::assertSame('captcha_expired', $result['code']);
        self::assertNotSame('', $result['message']);
    }

    public function testVerifyRejectsTamperedToken(): void
    {
        $service = new CaptchaService();
        $issued = $service->issue();
        $answer = self::solveQuestion($issued['question']);

        [$payload, $signature] = explode('.', $issued['captcha_token'], 2);
        $tamperedPayload = substr($payload, 0, -1) . (substr($payload, -1) === 'A' ? 'B' : 'A');
        $result = $service->verify($tamperedPayload . '.' . $signature, (string)$answer);

        self::assertFalse($result['ok']);
        self::assertSame('invalid_captcha', $result['code']);

        $result2 = $service->verify($payload . '.' . substr($signature, 0, -1), (string)$answer);
        self::assertFalse($result2['ok']);
        self::assertSame('invalid_captcha', $result2['code']);

        $result3 = $service->verify('not-a-token', (string)$answer);
        self::assertFalse($result3['ok']);
        self::assertSame('invalid_captcha', $result3['code']);
    }

    public function testVerifyRejectsReplayedToken(): void
    {
        $service = new CaptchaService();
        $issued = $service->issue();
        $answer = self::solveQuestion($issued['question']);

        $first = $service->verify($issued['captcha_token'], (string)$answer);
        self::assertSame(['ok' => true], $first);

        $second = $service->verify($issued['captcha_token'], (string)$answer);
        self::assertFalse($second['ok']);
        self::assertSame('captcha_replayed', $second['code']);
        self::assertNotSame('', $second['message']);
    }

    public function testControllerExposesPublicCaptchaEndpointAndVerifiesBeforeServiceCalls(): void
    {
        $controller = self::repoFile('backend/controllers/api/v1/parent/RegistrationController.php');

        self::assertStringContainsString("'captcha' => ['GET', 'OPTIONS']", $controller);
        self::assertStringContainsString("['register', 'find-child', 'captcha']", $controller);
        self::assertStringContainsString('public function actionCaptcha(): array', $controller);
        self::assertStringContainsString('success((new CaptchaService())->issue())', $controller);

        $findStart = strpos($controller, 'public function actionFindChild');
        $registerStart = strpos($controller, 'public function actionRegister');
        $paramsStart = strpos($controller, 'private function requestParams');
        self::assertNotFalse($findStart);
        self::assertNotFalse($registerStart);
        self::assertNotFalse($paramsStart);

        $findBody = substr($controller, $findStart, $registerStart - $findStart);
        self::assertStringContainsString('verifyCaptcha($params)', $findBody);
        self::assertLessThan(
            strpos($findBody, 'ParentRegistrationService'),
            strpos($findBody, 'verifyCaptcha($params)')
        );

        $registerBody = substr($controller, $registerStart, $paramsStart - $registerStart);
        self::assertStringContainsString('verifyCaptcha($params)', $registerBody);
        self::assertLessThan(
            strpos($registerBody, 'ParentRegistrationService'),
            strpos($registerBody, 'verifyCaptcha($params)')
        );

        self::assertStringContainsString("'website'", $controller);
        self::assertStringContainsString("'honeypot'", $controller);
        self::assertStringContainsString("'captcha_token'", $controller);
        self::assertStringContainsString("'captchaToken'", $controller);
        self::assertStringContainsString("'captcha_answer'", $controller);
        self::assertStringContainsString("'captchaAnswer'", $controller);
        self::assertStringContainsString("fail('captcha_invalid'", $controller);
        self::assertStringContainsString('429', $controller);
        self::assertStringContainsString('422', $controller);
    }

    private static function solveQuestion(string $question): int
    {
        self::assertSame(
            1,
            preg_match('/Сколько будет (\d+) ([+-]) (\d+)\?/u', $question, $matches),
            'Unexpected captcha question format: ' . $question
        );

        $left = (int)$matches[1];
        $right = (int)$matches[3];

        return $matches[2] === '+' ? $left + $right : $left - $right;
    }

    private static function decodePayload(string $token): array
    {
        $parts = explode('.', $token);
        self::assertCount(2, $parts);
        $padded = strtr($parts[0], '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder !== 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }
        $json = base64_decode($padded, true);
        self::assertIsString($json);
        $payload = json_decode($json, true);
        self::assertIsArray($payload);

        return $payload;
    }

    private static function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        self::assertFileExists($file);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
