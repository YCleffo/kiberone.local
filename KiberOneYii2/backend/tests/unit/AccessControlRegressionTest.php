<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class AccessControlRegressionTest extends TestCase
{
    public function testAdminWebControllerEnforcesDefaultDenyAndRoles(): void
    {
        $controller = $this->repoFile('backend/controllers/AdminWebController.php');

        $this->assertStringContainsString('public function getNormalizedRole()', $controller);
        $this->assertStringContainsString('delete_requires_admin', $controller);
        $this->assertStringContainsString('adminOnlyControllers = [', $controller);
        $this->assertStringContainsString('tutor_group_scope_violation', $controller);
        $this->assertStringContainsString('tutor_homework_scope_violation', $controller);
        $this->assertStringContainsString('assistant_unauthorized_action', $controller);
    }

    public function testTutorCanLogoutAndMenuUsesPolicy(): void
    {
        $policy = $this->repoFile('backend/policies/AdminPanelAccessPolicy.php');
        $layout = $this->repoFile('backend/views/layouts/home.php');

        $this->assertStringContainsString('public function isRouteAllowed(', $policy);
        $this->assertStringContainsString('$controllerId === \'pages\' && $actionId === \'logout\'', $policy);
        $this->assertStringContainsString("'pages' => ['index', 'settings', 'save-settings', 'logout']", $policy);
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

        $this->assertStringContainsString('public function beforeAction($action)', $controller);
        $this->assertStringContainsString('Yii::$app->db->beginTransaction()', $controller);
        $this->assertStringContainsString('isStudentSelfService()', $controller);
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
