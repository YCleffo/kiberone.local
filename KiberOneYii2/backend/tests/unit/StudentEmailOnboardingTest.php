<?php

namespace backend\tests\unit;

use app\models\Users;
use backend\controllers\api\v1\BaseApiController;
use backend\serializers\AccountSerializer;
use backend\services\auth\EmailChangeService;
use backend\services\auth\PasswordService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class StudentEmailOnboardingTest extends TestCase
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

    public function testMustChangePasswordAllowlistContainsEmailChangeRoutes(): void
    {
        $reflection = new ReflectionClass(BaseApiController::class);
        $constant = $reflection->getReflectionConstant('MUST_CHANGE_PASSWORD_ALLOWED_ROUTES');
        self::assertNotFalse($constant);

        $routes = $constant->getValue();
        self::assertIsArray($routes);
        self::assertContains('api/v1/auth/request-email-change', $routes);
        self::assertContains('api/v1/auth/confirm-email-change', $routes);
        self::assertContains('api/v1/auth/me', $routes);
        self::assertContains('api/v1/student/profile/password', $routes);
    }

    public function testSerializerReportsPlaceholderAndNeedsEmailSetupForFirstLoginStudent(): void
    {
        /** @var Users $student */
        $student = $this->createStudent('onboarding');
        $placeholder = 'onboarding_' . bin2hex(random_bytes(6)) . '@kiberone.local';
        $student->email = $placeholder;
        $student->email_normalized = $placeholder;
        $student->must_change = 1;
        self::assertTrue($student->save(false, ['email', 'email_normalized', 'must_change']));

        $account = AccountSerializer::serialize('student', $student);
        self::assertTrue($account['mustChangePassword']);
        self::assertTrue($account['emailIsPlaceholder']);
        self::assertTrue($account['needsEmailSetup']);

        $student->must_change = 0;
        self::assertTrue($student->save(false, ['must_change']));
        $account = AccountSerializer::serialize('student', $student);
        self::assertFalse($account['mustChangePassword']);
        self::assertTrue($account['emailIsPlaceholder']);
        self::assertFalse($account['needsEmailSetup']);

        $realEmail = 'onboarding_' . bin2hex(random_bytes(6)) . '@example.com';
        $student->email = $realEmail;
        $student->email_normalized = $realEmail;
        $student->must_change = 1;
        self::assertTrue($student->save(false, ['email', 'email_normalized', 'must_change']));
        $account = AccountSerializer::serialize('student', $student);
        self::assertTrue($account['mustChangePassword']);
        self::assertFalse($account['emailIsPlaceholder']);
        self::assertFalse($account['needsEmailSetup']);
    }

    public function testSerializerNeverRequestsEmailSetupForNonStudent(): void
    {
        $admin = $this->createAdmin('admin');
        $placeholder = 'staff_' . bin2hex(random_bytes(6)) . '@kiberone.local';
        $admin->email = $placeholder;
        $admin->email_normalized = $placeholder;
        $admin->must_change = 1;
        self::assertTrue($admin->save(false, ['email', 'email_normalized', 'must_change']));

        $account = AccountSerializer::serialize('staff', $admin);
        self::assertTrue($account['mustChangePassword']);
        self::assertTrue($account['emailIsPlaceholder']);
        self::assertFalse($account['needsEmailSetup']);
    }

    public function testPlaceholderEmailRejectedOnRequestAndConfirm(): void
    {
        /** @var Users $student */
        $student = $this->createStudent('placeholder');
        $service = new EmailChangeService();

        $expectedMessage = 'Укажите реальный email (адреса-заглушки недопустимы).';
        foreach (['new@kiberone.local', 'new@test.local', ''] as $attempt) {
            $result = $service->request('student', (int)$student->id, $attempt);
            self::assertFalse($result['success']);
            self::assertSame('invalid_email', $result['code']);
            self::assertSame(422, $result['status']);
            self::assertSame($expectedMessage, $result['message']);
        }

        $confirm = $service->confirm('student', (int)$student->id, 'new@kiberone.local', '123456');
        self::assertFalse($confirm['success']);
        self::assertSame('invalid_email', $confirm['code']);
        self::assertSame(422, $confirm['status']);
        self::assertSame($expectedMessage, $confirm['message']);
    }

    public function testPlaceholderCurrentEmailIsNotReportedAsUnchanged(): void
    {
        /** @var Users $student */
        $student = $this->createStudent('sameplaceholder');
        $placeholder = 'same_' . bin2hex(random_bytes(6)) . '@kiberone.local';
        $student->email = $placeholder;
        $student->email_normalized = $placeholder;
        self::assertTrue($student->save(false, ['email', 'email_normalized']));

        $result = (new EmailChangeService())->request('student', (int)$student->id, $placeholder);
        self::assertFalse($result['success']);
        self::assertSame('invalid_email', $result['code']);
        self::assertSame(422, $result['status']);
    }

    public function testPlaceholderDetectionCoversEmptyAndLocalDomains(): void
    {
        self::assertTrue(PasswordService::isPlaceholderEmail(''));
        self::assertTrue(PasswordService::isPlaceholderEmail('user@kiberone.local'));
        self::assertTrue(PasswordService::isPlaceholderEmail('user@school.local'));
        self::assertFalse(PasswordService::isPlaceholderEmail('user@example.com'));
    }

    public function testConfirmSkipsSecurityAlertForPlaceholderPreviousEmail(): void
    {
        $source = $this->repoFile('backend/services/auth/EmailChangeService.php');
        self::assertStringContainsString(
            '!PasswordService::isPlaceholderEmail($previousEmail)',
            $source
        );
        self::assertMatchesRegularExpression(
            '/!PasswordService::isPlaceholderEmail\(\$previousEmail\).*sendSecurityAlert\(\$previousEmail/s',
            $source
        );
    }

    public function testRequestWrapsMailDeliveryInThrowableCatch(): void
    {
        $source = $this->repoFile('backend/services/auth/EmailChangeService.php');
        self::assertMatchesRegularExpression(
            '/try\s*\{\s*\$sent = EmailService::sendHtmlEmail\(.*?\}\s*catch \(\\\\Throwable \$exception\)/s',
            $source
        );
        self::assertStringContainsString('revokeChallengeAfterDeliveryFailure($challenge)', $source);
        self::assertStringContainsString("'email_delivery_failed'", $source);
        self::assertStringContainsString('502', $source);
    }

    public function testEmailChangeTemplateReceivesAndRendersCode(): void
    {
        $template = $this->repoFile('common/mail/change-email-html.php');
        self::assertStringContainsString("'code' => \$code", $template);

        $layout = $this->repoFile('common/mail/kiberone/template.php');
        self::assertStringContainsString('Html::encode($code)', $layout);
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
