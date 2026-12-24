<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;
use backend\services\settings\AdminPanelPreferences;
use backend\services\settings\PreferenceCleanup;
use backend\services\settings\SettingsService;

final class SettingsCanonicalRegressionTest extends TestCase
{
    public function testRetiredPreferencesAreRemovedAndLiveValuesArePreserved(): void
    {
        $cleaned = PreferenceCleanup::clean([
            'uiShapeScale' => 150,
            'theme' => 'dark',
            'timeColumn' => true,
            'bgVisRadius' => 80,
            'bgVisBassShake' => true,
            'allow_audio_calls' => true,
        ], SettingsService::SCOPE_WEBAPP);

        self::assertSame(['theme' => 'dark', 'bgVisBassShake' => true, 'uiRadius' => 18], $cleaned);
        self::assertSame(['uiRadius' => 9], PreferenceCleanup::clean([
            'uiRadius' => 9, 'uiShapeScale' => 150,
        ], SettingsService::SCOPE_WEBAPP));
    }

    public function testNestedEqualizerListsSurviveSettingsNormalization(): void
    {
        $payload = ['chatAudioEqualizer' => [
            'eqBandGains' => [1, -2, 3],
            'compressorSettings' => ['threshold' => -18, 'ratio' => 4],
        ]];
        self::assertSame($payload, (new SettingsService())->normalizePayload($payload));
    }

    public function testAdminSettingsAcceptOnlySupportedControls(): void
    {
        $resolved = AdminPanelPreferences::resolve(['theme' => 'dark', 'defaultLanding' => 'groups', 'tableDensity' => 'invalid']);
        self::assertSame('dark', $resolved['theme']);
        self::assertSame('default', $resolved['tableDensity']);
        self::assertArrayNotHasKey('defaultLanding', $resolved);
    }

    public function testAdminThemeAndGeometryPreferencesAreValidated(): void
    {
        foreach (AdminPanelPreferences::themes() as $id => $theme) {
            self::assertSame($id, AdminPanelPreferences::resolve(['theme' => $id])['theme']);
            self::assertNotEmpty($theme['tokens']['--surface-primary']);
            self::assertNotEmpty($theme['tokens']['--text-on-accent']);
        }
        $selected = AdminPanelPreferences::resolve(['theme' => 'hanok', 'uiRadius' => '24', 'uiSpacing' => '75', 'pageSize' => '100']);
        self::assertSame(24, $selected['uiRadius']);
        self::assertSame(75, $selected['uiSpacing']);
        self::assertSame(100, $selected['pageSize']);
        self::assertSame($selected, AdminPanelPreferences::resolve(['theme' => [], 'uiRadius' => 999, 'uiSpacing' => false, 'pageSize' => 500], $selected));
        self::assertSame(0, AdminPanelPreferences::resolve(['uiRadius' => 0])['uiRadius']);
    }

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
