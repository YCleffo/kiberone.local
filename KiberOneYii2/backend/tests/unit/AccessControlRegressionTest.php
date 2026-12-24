<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class AccessControlRegressionTest extends TestCase
{
    public function testAdminWebControllerEnforcesAdminOnlyPanel(): void
    {
        $controller = $this->repoFile('backend/controllers/AdminWebController.php');

        $this->assertStringContainsString('public function getNormalizedRole()', $controller);
        $this->assertStringContainsString('assertAdminRoleAllowed', $controller);
        $this->assertStringContainsString('admin_panel_requires_admin', $controller);
        $this->assertStringNotContainsString('adminOnlyControllers = [', $controller);
        $this->assertStringNotContainsString('delete_requires_admin', $controller);
    }

    public function testLogoutAllowedAndMenuUsesPolicy(): void
    {
        $policy = $this->repoFile('backend/policies/AdminPanelAccessPolicy.php');
        $layout = $this->repoFile('backend/views/layouts/home.php');

        $this->assertStringContainsString('public function isRouteAllowed(', $policy);
        $this->assertStringContainsString('$controllerId === \'pages\' && $actionId === \'logout\'', $policy);
        $this->assertStringContainsString('Доступ в панель управления разрешён только администраторам и суперадминам.', $policy);
        $this->assertStringNotContainsString('ACTION_MATRIX', $policy);
        $this->assertStringNotContainsString('ADMIN_ONLY_CONTROLLERS', $policy);
        $this->assertStringContainsString('$canBackendRoute', $layout);
        $this->assertStringContainsString('array_filter(', $layout);
        $this->assertStringContainsString('$canBackendRoute($id, \'index\')', $layout);
    }

    public function testBackend404UsesAppLayoutAndCleanRootHtaccess(): void
    {
        $rootHtaccess = $this->repoFile('.htaccess');
        $errorView = $this->repoFile('backend/views/site/error.php');

        $this->assertStringContainsString('Options -Indexes', $rootHtaccess);
        $this->assertStringNotContainsString('frontend/web', $rootHtaccess);
        $this->assertStringNotContainsString('/backend/web/$1', $rootHtaccess);
        $this->assertStringNotContainsString('admin\.kiber', $rootHtaccess);
        $this->assertStringContainsString('HTTP:X-Forwarded-Proto', $rootHtaccess);
        $this->assertStringContainsString('backend-error-refresh', $errorView);
        $this->assertStringContainsString('backend-error-redirect', $errorView);
        $this->assertStringContainsString('/pages/index', $errorView);
    }

    public function testUsersControllerEnforcesAccessControls(): void
    {
        $controller = $this->repoFile('backend/controllers/UsersController.php');
        $base = $this->repoFile('backend/controllers/AdminWebController.php');

        $this->assertStringContainsString('class UsersController extends AdminWebController', $controller);
        // Массовое удаление с транзакцией предоставлено общим CredentialActionsTrait.
        $this->assertStringContainsString('use CredentialActionsTrait;', $controller);
        $trait = $this->repoFile('backend/controllers/trait/CredentialActionsTrait.php');
        $this->assertStringContainsString('Yii::$app->db->beginTransaction()', $trait);
        $this->assertStringContainsString('Доступ в панель управления разрешён только администраторам и суперадминам.', $base);
        $this->assertStringContainsString('assertRouteAllowed', $base);
        $this->assertStringNotContainsString('LoginFormStudent', $controller);
        $this->assertStringNotContainsString('function actionLogin(', $controller);
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
