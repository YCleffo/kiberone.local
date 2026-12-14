<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class ApiV1RouteMigrationRegressionTest extends TestCase
{
    public function testOnlyApiV1RoutesRemainForApplicationApi(): void
    {
        $config = $this->repoFile('backend/config/main.php');

        $this->assertDoesNotMatchRegularExpression("/api\\/v1.*=> 'api(?!\\/v1)/", $config);
        $this->assertDoesNotMatchRegularExpression("/'[^']*api-user[^']*'/", $config);
        $this->assertDoesNotMatchRegularExpression("/'[^']*api-parent[^']*'/", $config);
        $this->assertStringNotContainsString("'POST api/login'", $config);
        $this->assertStringNotContainsString("'POST api/logout'", $config);
        $this->assertStringNotContainsString("'POST api/restore-password'", $config);
        $this->assertStringNotContainsString("'POST api/confirm-password-reset'", $config);
        $this->assertStringNotContainsString('api/v1/auth/legacy-login', $config);
        $this->assertStringNotContainsString('api/v1/auth/legacy-parent-login', $config);
        $this->assertStringNotContainsString('api/v1/auth/legacy-logout', $config);
        $this->assertStringNotContainsString('api/v1/media/legacy-chat', $config);
        $this->assertStringNotContainsString('api/v1/media/<id', $config);
        $this->assertStringNotContainsString("'GET api/v1/chat-media/<id:\\d+>/download' => 'api/v1/media/chat-media-download'", $config);
    }

    public function testLegacyApiControllersAndBridgeAreDeleted(): void
    {
        foreach ([
            'backend/controllers/ApiController.php',
            'backend/controllers/ApiUserController.php',
            'backend/controllers/ApiParentController.php',
            'backend/components/auth/LegacyApiSessionBridgeAuth.php',
        ] as $path) {
            $this->assertFileDoesNotExist($this->repoPath($path), "{$path} must stay deleted.");
        }
    }

    public function testMigratedControllersExist(): void
    {
        foreach ([
            'backend/controllers/api/v1/staff/GroupsController.php',
            'backend/controllers/api/v1/staff/UsersController.php',
            'backend/controllers/api/v1/staff/ProfileController.php',
            'backend/controllers/api/v1/staff/ModulesController.php',
            'backend/controllers/api/v1/staff/TasksController.php',
            'backend/controllers/api/v1/staff/AttendanceController.php',
            'backend/controllers/api/v1/student/ProfileController.php',
            'backend/controllers/api/v1/parent/ProfileController.php',
            'backend/controllers/api/v1/chat/UserController.php',
        ] as $path) {
            $this->assertFileExists($this->repoPath($path));
        }
    }

    public function testAuthKeyBearerFallbackIsRemovedFromApiAuth(): void
    {
        $multiBearer = $this->repoFile('backend/components/MultiBearerAuth.php');
        $params = $this->repoFile('backend/config/params.php');
        $runtimeValidator = $this->repoFile('backend/components/RuntimeConfigValidator.php');

        $this->assertStringContainsString('ApiSessionResolver', $multiBearer);
        $this->assertStringNotContainsString('allowLegacyAuthKeyFallback', $multiBearer);
        $this->assertStringNotContainsString('authenticateSilently', $multiBearer);
        $this->assertStringNotContainsString('parent::authenticate', $multiBearer);
        $this->assertStringNotContainsString('api.allowLegacyAuthKeyFallback', $params);
        $this->assertStringNotContainsString('KIBERONE_API_ALLOW_LEGACY_AUTH_KEY_FALLBACK', $runtimeValidator);
    }

    private function repoFile(string $path): string
    {
        $contents = file_get_contents($this->repoPath($path));
        self::assertIsString($contents);

        return $contents;
    }

    private function repoPath(string $path): string
    {
        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    }
}
