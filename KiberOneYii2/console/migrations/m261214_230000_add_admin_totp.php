<?php

use yii\db\Migration;

/**
 * Adds TOTP two-factor authentication columns to admins.
 */
final class m261214_230000_add_admin_totp extends Migration
{
    private const COLUMNS = [
        'totp_secret' => '`totp_secret` varchar(255) NULL DEFAULT NULL',
        'totp_enabled' => '`totp_enabled` tinyint(1) NOT NULL DEFAULT 0',
        'totp_recovery_codes' => '`totp_recovery_codes` json NULL DEFAULT NULL',
        'totp_enabled_at' => '`totp_enabled_at` datetime NULL DEFAULT NULL',
    ];

    public function up(): bool
    {
        $schema = $this->db->getSchema()->getTableSchema('{{%admins}}', true);
        if ($schema === null) {
            return true;
        }

        foreach (self::COLUMNS as $column => $definition) {
            if ($schema->getColumn($column) !== null) {
                continue;
            }
            $this->execute('ALTER TABLE {{%admins}} ADD COLUMN ' . $definition);
        }

        return true;
    }

    public function down(): bool
    {
        $schema = $this->db->getSchema()->getTableSchema('{{%admins}}', true);
        if ($schema === null) {
            return true;
        }

        foreach (array_reverse(array_keys(self::COLUMNS)) as $column) {
            if ($schema->getColumn($column) === null) {
                continue;
            }
            $this->execute('ALTER TABLE {{%admins}} DROP COLUMN `' . $column . '`');
        }

        return true;
    }
}
