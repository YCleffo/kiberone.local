<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class NotificationSoundDefaultTest extends TestCase
{
    private function repoFile(string $relativePath): string
    {
        $path = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $contents = file_get_contents($path);
        self::assertIsString($contents, "File not found: {$path}");
        return $contents;
    }

    private function projectFile(string $relativePath): string
    {
        $path = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $contents = file_get_contents($path);
        self::assertIsString($contents, "File not found: {$path}");
        return $contents;
    }

    public function testMigrationDisablesWebappSoundDefaultsIdempotentlyWithJsonSet(): void
    {
        $migration = $this->repoFile('console/migrations/m261214_240000_disable_notification_sound_default.php');

        self::assertStringContainsString('JSON_SET(', $migration);
        self::assertStringContainsString("'$.isNotificationSoundEnabled'", $migration);
        self::assertStringContainsString("'$.isHapticAudioEnabled'", $migration);
        self::assertStringContainsString("`scope` = 'webapp'", $migration);
        self::assertStringContainsString('JSON_EXTRACT(', $migration);
        self::assertStringContainsString('JSON_UNQUOTE(', $migration);
        self::assertStringContainsString('`version` = `version` + 1', $migration);
        self::assertStringContainsString('account_settings', $migration);
        self::assertStringContainsString('public function down(): bool', $migration);
    }

    public function testFrontendDefaultsAndOneTimeLocalStorageMigrationKeepSoundOff(): void
    {
        $modalStore = $this->projectFile('KiberOne/src/app/stores/interface/modalStore.js');
        self::assertMatchesRegularExpression('/isNotificationSoundEnabled:\s*false/', $modalStore);
        self::assertMatchesRegularExpression('/isHapticAudioEnabled:\s*false/', $modalStore);
        self::assertStringContainsString('if (!this.isNotificationSoundEnabled) return', $modalStore);
        self::assertStringContainsString('migrateNotificationSoundDefaults()', $modalStore);
        self::assertStringContainsString('this.isNotificationSoundEnabled = false', $modalStore);
        self::assertStringContainsString(
            'syncSystemSoundsEnabled(this.isNotificationSoundEnabled === true)',
            $modalStore
        );

        $systemAudio = $this->projectFile('KiberOne/src/features/settings/lib/systemAudio.js');
        self::assertStringContainsString('notificationSoundDefaultsVersion', $systemAudio);
        self::assertStringContainsString("'isHapticAudioEnabled'", $systemAudio);
        self::assertStringContainsString('export const migrateNotificationSoundDefaults', $systemAudio);
        self::assertStringContainsString('syncSystemSoundsEnabled(readStoredSoundState())', $systemAudio);
    }

    public function testChatSoundRequiresNotificationSoundEnabled(): void
    {
        $messagesStore = $this->projectFile('KiberOne/src/features/chat/stores/modules/messagesStore.js');
        self::assertStringContainsString('modalStore.isNotificationSoundEnabled === true', $messagesStore);
        self::assertStringContainsString('modalStore.playNotificationSound()', $messagesStore);

        $chatSettings = $this->projectFile('KiberOne/src/features/chat/stores/chatNotificationSettingsStore.js');
        self::assertStringContainsString('soundEnabled: false', $chatSettings);
    }

    public function testDeployGuideDocumentsInformationSchemaStatsExpiry(): void
    {
        $deploy = $this->projectFile('scripts/shared-hosting/DEPLOY.md');
        self::assertStringContainsString('information_schema_stats_expiry', $deploy);
        self::assertStringContainsString('SET PERSIST information_schema_stats_expiry = 0;', $deploy);
        self::assertStringContainsString('php yii maintenance/optimize', $deploy);
    }
}
