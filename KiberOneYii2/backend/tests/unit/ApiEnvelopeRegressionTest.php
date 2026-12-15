<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

/**
 * Regression test: native controllers use serviceResult() adapter,
 * ensuring a canonical { success, data } / { success, error } envelope.
 */
final class ApiEnvelopeRegressionTest extends TestCase
{
    /**
     * BaseApiController must expose the serviceResult() adapter.
     */
    public function testBaseApiControllerHasServiceResultMethod(): void
    {
        $source = $this->repoFile('backend/controllers/api/v1/BaseApiController.php');

        $this->assertStringContainsString('protected function serviceResult(', $source);
        $this->assertStringContainsString('$this->success(', $source);
        $this->assertStringContainsString('$this->fail(', $source);
    }

    /**
     * BaseApiController must handle exceptions and expose request id on server errors.
     */
    public function testExceptionHandlingAndRequestId(): void
    {
        $source = $this->repoFile('backend/controllers/api/v1/BaseApiController.php');

        $this->assertStringContainsString('public function runAction($id, $params = [])', $source);
        $this->assertStringContainsString('catch (\Throwable $exception)', $source);
        $this->assertStringNotContainsString('Yii::error($exception', $source);
        $this->assertStringContainsString('get_class($exception)', $source);
        $this->assertStringContainsString('errorInfo', $source);
        $this->assertStringContainsString("'Произошла внутренняя ошибка сервера.'", $source);
        $this->assertStringContainsString('requestId', $source);
        $this->assertStringContainsString('request_id', $source);
    }

    /**
     * API JSON responses must remain canonical JSON, not a legacy encrypted wrapper.
     */
    public function testApiResponsesAreNotWrappedInLegacyEncryption(): void
    {
        $config = $this->repoFile('backend/config/main.php');

        $this->assertStringNotContainsString('SecurityHelper::encrypt', $config);
        $this->assertStringNotContainsString("'encrypted' => true", $config);
        $this->assertStringNotContainsString("'ciphertext' =>", $config);
        $this->assertStringContainsString("'success' => false", $config);
        $this->assertStringContainsString("'code' => 'legacy_encryption_disabled'", $config);
    }


    /**
     * Staff controllers must route service results through serviceResult().
     *
     * @dataProvider staffControllerProvider
     */
    public function testStaffControllersUseServiceResult(string $relativePath): void
    {
        $source = $this->repoFile($relativePath);

        $this->assertStringContainsString(
            'serviceResult(',
            $source,
            "{$relativePath} must wrap service returns via serviceResult()."
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function staffControllerProvider(): array
    {
        return [
            'AttendanceController' => ['backend/controllers/api/v1/staff/AttendanceController.php'],
            'GroupsController' => ['backend/controllers/api/v1/staff/GroupsController.php'],
            'ModulesController' => ['backend/controllers/api/v1/staff/ModulesController.php'],
            'ProfileController' => ['backend/controllers/api/v1/staff/ProfileController.php'],
            'TasksController' => ['backend/controllers/api/v1/staff/TasksController.php'],
            'UsersController' => ['backend/controllers/api/v1/staff/UsersController.php'],
        ];
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
