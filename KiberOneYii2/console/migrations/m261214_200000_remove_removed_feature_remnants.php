<?php

use yii\db\Expression;
use yii\db\Migration;

/**
 * Removes remnants of deleted calls/storage/device subsystems:
 * unused api_session device binding column and obsolete privacy keys.
 */
final class m261214_200000_remove_removed_feature_remnants extends Migration
{
    private const REMOVED_PRIVACY_KEYS = [
        'allow_audio_calls',
        'allow_video_calls',
        'allow_screen_share',
    ];

    public function up(): bool
    {
        $schema = $this->db->getSchema();
        $sessionSchema = $schema->getTableSchema('api_session', true);
        if ($sessionSchema !== null) {
            if ($this->indexExists('api_session', 'idx_api_session_device')) {
                $this->db->createCommand('ALTER TABLE `api_session` DROP INDEX `idx_api_session_device`')->execute();
            }
            if ($sessionSchema->getColumn('device_id_hash') !== null) {
                $this->db->createCommand('ALTER TABLE `api_session` DROP COLUMN `device_id_hash`')->execute();
            }
        }

        if ($schema->getTableSchema('account_settings', true) !== null) {
            $this->stripRemovedPrivacyKeys();
        }

        return true;
    }

    public function down(): bool
    {
        $schema = $this->db->getSchema();
        $sessionSchema = $schema->getTableSchema('api_session', true);
        if ($sessionSchema !== null) {
            if ($sessionSchema->getColumn('device_id_hash') === null) {
                $this->db->createCommand(
                    'ALTER TABLE `api_session` ADD COLUMN `device_id_hash` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `user_agent_hash`'
                )->execute();
            }
            if (!$this->indexExists('api_session', 'idx_api_session_device')) {
                $this->db->createCommand(
                    'ALTER TABLE `api_session` ADD INDEX `idx_api_session_device` (`actor_type`, `actor_id`, `device_id_hash`, `revoked_at`)'
                )->execute();
            }
        }
        echo "Removed privacy keys cannot be restored automatically.\n";

        return true;
    }

    private function stripRemovedPrivacyKeys(): void
    {
        $rows = $this->db->createCommand('SELECT id, payload_json FROM account_settings')->queryAll();
        foreach ($rows as $row) {
            $decoded = $this->decodePayload($row['payload_json']);
            if (!is_array($decoded)) {
                continue;
            }
            $changed = false;
            foreach (self::REMOVED_PRIVACY_KEYS as $key) {
                if (array_key_exists($key, $decoded)) {
                    unset($decoded[$key]);
                    $changed = true;
                }
            }
            if (!$changed) {
                continue;
            }
            $encoded = json_encode(
                $decoded,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
            $this->db->createCommand()->update(
                'account_settings',
                [
                    'payload_json' => $encoded,
                    'version' => new Expression('version + 1'),
                    'updated_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s.u'),
                ],
                ['id' => $row['id']]
            )->execute();
        }
    }

    private function decodePayload(mixed $raw): mixed
    {
        $decoded = json_decode((string)$raw, true);
        while (is_string($decoded)) {
            $next = json_decode($decoded, true);
            if ($next === null && json_last_error() !== JSON_ERROR_NONE) {
                break;
            }
            $decoded = $next;
        }

        return $decoded;
    }

    private function indexExists(string $table, string $index): bool
    {
        return $this->db->createCommand(
            'SHOW INDEX FROM `' . $table . '` WHERE Key_name = :name',
            [':name' => $index]
        )->queryScalar() !== false;
    }
}
