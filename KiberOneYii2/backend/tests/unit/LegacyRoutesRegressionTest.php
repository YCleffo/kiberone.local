<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class LegacyRoutesRegressionTest extends TestCase
{
    public function testLegacyApiControllersStayDeleted(): void
    {
        foreach ([
            'backend/controllers/ApiController.php',
            'backend/controllers/ApiUserController.php',
            'backend/controllers/ApiParentController.php',
            'backend/components/auth/LegacyApiSessionBridgeAuth.php',
        ] as $path) {
            $this->assertFileDoesNotExist($this->repoPath($path), "{$path} must not return.");
        }
    }

    public function testLegacyApiRouteAliasesStayDeleted(): void
    {
        $config = $this->repoFile('backend/config/main.php');
        $authController = $this->repoFile('backend/controllers/api/v1/AuthController.php');

        foreach ([
            'api-user/',
            'api-parent/',
            'api/v1/auth/legacy-login',
            'api/v1/auth/legacy-parent-login',
            'api/v1/auth/legacy-logout',
            'compat.legacy_route.accessed',
        ] as $legacyNeedle) {
            $this->assertStringNotContainsString($legacyNeedle, $config);
            $this->assertStringNotContainsString($legacyNeedle, $authController);
        }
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
