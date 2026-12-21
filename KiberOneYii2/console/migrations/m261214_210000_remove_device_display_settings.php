<?php

use yii\db\Expression;
use yii\db\Migration;

/**
 * Removes leftover PC-management (Veyon/notebooks) display preferences from account settings.
 */
final class m261214_210000_remove_device_display_settings extends Migration
{
    private const REMOVED_DEVICE_SETTING_KEYS = [
        'deviceViewMode',
        'deviceGridDensity',
        'deviceShowOffline',
        'deviceShowRevoked',
        'deviceAutoRefresh',
    ];

    public function up(): bool
    {
        if ($this->db->getSchema()->getTableSchema('account_settings', true) === null) {
            return true;
        }

        $rows = $this->db->createCommand('SELECT id, payload_json FROM account_settings')->queryAll();
        foreach ($rows as $row) {
            $decoded = $this->decodePayload($row['payload_json']);
            if (!is_array($decoded)) {
                continue;
            }
            $changed = false;
            foreach (self::REMOVED_DEVICE_SETTING_KEYS as $key) {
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

        return true;
    }

    public function down(): bool
    {
        echo "Removed device display settings cannot be restored automatically.\n";

        return false;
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
}
