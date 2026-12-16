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
                $this->dropEmptyOrArchiveTable($table);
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

    /**
     * Empty obsolete tables are dropped; non-empty tables are archived instead
     * of losing production data.
     */
    private function dropEmptyOrArchiveTable(string $table): void
    {
        $schema = $this->db->getSchema()->getTableSchema($table, true);
        if ($schema === null) {
            return;
        }

        $rawName = (string)$schema->name;
        $rows = (int)(new \yii\db\Query())->from($schema->fullName)->count('*', $this->db);
        if ($rows === 0) {
            $this->dropTable($table);
            echo "Dropped empty obsolete table {$table}.\n";

            return;
        }

        $suffix = '_backup_' . date('Ymd_His');
        $baseName = substr($rawName, 0, max(1, 64 - strlen($suffix)));
        $backupName = $baseName . $suffix;
        $counter = 1;
        while ($this->db->getSchema()->getTableSchema($backupName, true) !== null) {
            $counterSuffix = $suffix . '_' . $counter;
            $backupName = substr($rawName, 0, max(1, 64 - strlen($counterSuffix))) . $counterSuffix;
            $counter++;
        }

        $this->db->createCommand()->renameTable($rawName, $backupName)->execute();
        echo "Table {$table} contains {$rows} row(s) and was kept as backup {$backupName}.\n";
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
