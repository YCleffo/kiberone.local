<?php

use yii\db\Migration;

/**
 * Drops obsolete tables and adds indexes required by auth, search and notifications.
 */
final class m261214_190000_cleanup_legacy_tables_and_indexes extends Migration
{
    public function up(): bool
    {
        $db = $this->db;
        $schema = $db->getSchema();
        $obsoleteTables = [
            'kiberone_metrics',
            'legacy_education_rows',
            'outbox_event',
            'notification_delivery',
            'notifications',
        ];

        $db->createCommand('SET FOREIGN_KEY_CHECKS = 0')->execute();
        try {
            foreach ($obsoleteTables as $table) {
                if ($schema->getTableSchema($table, true) !== null) {
                    $this->dropTable($table);
                }
            }
        } finally {
            $db->createCommand('SET FOREIGN_KEY_CHECKS = 1')->execute();
        }

        $this->addIndexIfMissing('users', 'idx_users_email_normalized', '`email_normalized`');
        $this->addIndexIfMissing('users', 'idx_users_name', '`last_name`, `first_name`');
        $this->addIndexIfMissing('admins', 'idx_admins_email_normalized', '`email_normalized`');
        $this->addIndexIfMissing(
            'admin_notifications',
            'idx_admin_notifications_visible',
            '`recipient_type`, `recipient_id`, `is_read`, `created_at`'
        );

        return true;
    }

    public function down(): bool
    {
        $this->dropIndexIfExists('admin_notifications', 'idx_admin_notifications_visible');
        $this->dropIndexIfExists('admins', 'idx_admins_email_normalized');
        $this->dropIndexIfExists('users', 'idx_users_name');
        $this->dropIndexIfExists('users', 'idx_users_email_normalized');
        echo "Removed obsolete tables cannot be restored automatically.\n";

        return true;
    }

    private function addIndexIfMissing(string $table, string $index, string $columns): void
    {
        if ($this->db->getSchema()->getTableSchema($table, true) === null) {
            return;
        }
        $exists = $this->db->createCommand(
            'SHOW INDEX FROM `' . $table . '` WHERE Key_name = :name',
            [':name' => $index]
        )->queryScalar();
        if ($exists !== false) {
            return;
        }
        $this->db->createCommand(
            'ALTER TABLE `' . $table . '` ADD INDEX `' . $index . '` (' . $columns . ')'
        )->execute();
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        if ($this->db->getSchema()->getTableSchema($table, true) === null) {
            return;
        }
        $exists = $this->db->createCommand(
            'SHOW INDEX FROM `' . $table . '` WHERE Key_name = :name',
            [':name' => $index]
        )->queryScalar();
        if ($exists === false) {
            return;
        }
        $this->db->createCommand('ALTER TABLE `' . $table . '` DROP INDEX `' . $index . '`')->execute();
    }
}
