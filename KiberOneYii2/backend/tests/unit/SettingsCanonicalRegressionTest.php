<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class SettingsCanonicalRegressionTest extends TestCase
{
    public function testSettingsServiceRequiresCanonicalTable(): void
    {
        $service = $this->repoFile('backend/services/settings/SettingsService.php');

        $this->assertStringContainsString('private function assertTableExists()', $service);
        $this->assertStringContainsString('Требуется таблица account_settings.', $service);
        $this->assertStringContainsString('saveCanonical(', $service);
        $this->assertStringNotContainsString('compat.account_settings.', $service);
        $this->assertStringNotContainsString('saveWithLegacy', $service);
    }

    public function testNativeSettingsControllerDoesNotImplicitlyWriteLegacySettings(): void
    {
        $controller = $this->repoFile('backend/controllers/api/v1/SettingsController.php');

        $this->assertStringContainsString('$service->saveCanonical(', $controller);
        $this->assertStringContainsString("return \$this->fail('settings_unavailable'", $controller);
        $this->assertStringNotContainsString("hasAttribute('settings') ? 'settings' : null", $controller);
    }

    public function testSettingsServiceDoesNotReadLegacySettings(): void
    {
        $service = $this->repoFile('backend/services/settings/SettingsService.php');
        $this->assertStringNotContainsString('legacyActor', $service);
        $this->assertStringNotContainsString('legacyAttribute', $service);
    }

    public function testAccountSettingsRulesAndPayloadEncodes(): void
    {
        $model = $this->repoFile('backend/models/AccountSettings.php');
        $this->assertStringContainsString("[['payload_json'], 'safe']", $model);
        $this->assertStringContainsString('JSON_THROW_ON_ERROR', $model);
        $this->assertStringContainsString('$this->payload_json = $encoded;', $model);
        $this->assertStringContainsString('if (is_string($decoded)) {', $model);
    }

    public function testPrivacySettingsAreServerEnforced(): void
    {
        $settings = $this->repoFile('backend/services/settings/SettingsService.php');
        $privacy = $this->repoFile('backend/services/settings/PrivacySettingsService.php');
        $messages = $this->repoFile('backend/services/chat/MessageService.php');

        $this->assertStringContainsString("SCOPE_PRIVACY = 'privacy'", $settings);
        $this->assertStringContainsString('assertCanSendMessage', $privacy);
        $this->assertStringContainsString('assertCanSendMessage($chatId, $actor_chat_user_id)', $messages);
    }

    public function testRedirectSafeAndUsersControllerDeleteRestrictions(): void
    {
        $baseController = $this->repoFile('backend/controllers/AdminWebController.php');
        $this->assertStringContainsString('public function redirectSafe($url, $fallback = [\'index\'])', $baseController);
        $this->assertStringContainsString('$hostInfo = Yii::$app->request->hostInfo;', $baseController);

        $usersController = $this->repoFile('backend/controllers/UsersController.php');
        $this->assertStringContainsString('actionDelete($id)', $usersController);
        $this->assertStringContainsString('$identity = $this->currentStaff();', $usersController);
        $this->assertStringContainsString('$isAdmin = $identity->isAdmin();', $usersController);
        $this->assertStringContainsString('throw new ForbiddenHttpException(', $usersController);
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
