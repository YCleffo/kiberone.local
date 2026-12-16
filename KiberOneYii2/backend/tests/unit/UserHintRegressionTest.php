<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class UserHintRegressionTest extends TestCase
{
    public function testUserHintJsAvoidsInnerHTMLForProfileData(): void
    {
        $widget = $this->repoFile('backend/components/UserHint.php');

        // Verify that document.createElement and textContent are used
        $this->assertStringContainsString('document.createElement', $widget);
        $this->assertStringContainsString('textContent =', $widget);
        $this->assertStringNotContainsString('tooltipEl.innerHTML =', $widget);
    }

    public function testUserHintJsValidatesAvatarUrl(): void
    {
        $widget = $this->repoFile('backend/components/UserHint.php');

        // Verify that javascript:, data:, vbscript: are rejected
        $this->assertStringContainsString('javascript:', $widget);
        $this->assertStringContainsString('data:', $widget);
        $this->assertStringContainsString('vbscript:', $widget);
        $this->assertStringContainsString('isSafeUrl', $widget);
    }

    public function testUserHintJsHandlesTooltipRemovalOnNavigation(): void
    {
        $widget = $this->repoFile('backend/components/UserHint.php');

        // Verify navigation listeners are registered
        $this->assertStringContainsString('beforeunload', $widget);
        $this->assertStringContainsString('popstate', $widget);
        $this->assertStringContainsString('hashchange', $widget);
    }

    public function testAjaxInfoControllerActionIsStaffOnlyAndChecksScope(): void
    {
        $controller = $this->repoFile('backend/controllers/UsersController.php');

        $this->assertStringContainsString('public function actionAjaxInfo($id)', $controller);
        $this->assertStringContainsString('Yii::$app->user->isGuest', $controller);
        $this->assertStringContainsString('ForbiddenHttpException', $controller);
        $this->assertStringContainsString('assertObjectAllowed', $controller);
        $this->assertStringContainsString('adminPanelScope()', $controller);
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
