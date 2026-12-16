<?php

use yii\db\Migration;

final class m261214_180000_drop_storage_device_calls extends Migration
{
    public function up(): bool
    {
        $db = $this->db;
        $schema = $db->getSchema();

        $message = $schema->getTableSchema('{{%message}}', true);
        if ($message !== null && $message->getColumn('call_id') !== null) {
            try {
                $this->dropForeignKey('fk_message_call', '{{%message}}');
            } catch (\Throwable $e) {
            }
            try {
                $this->dropIndex('uq_message_call_id', '{{%message}}');
            } catch (\Throwable $e) {
            }
            $this->dropColumn('{{%message}}', 'call_id');
        }

        $tables = [
            'chat_call_participant',
            'chat_call_event',
            'chat_call',
            'device_commands',
            'device_enrollment_codes',
            'device_pair_codes',
            'device_request_nonces',
            'device_sessions',
            'devices',
            'storage_audit_event',
            'storage_change',
            'storage_cleanup_job',
            'storage_dav_credential',
            'storage_file_version',
            'storage_lock',
            'storage_upload',
            'storage_blob',
            'storage_node',
            'storage_space',
            'alembic_version',
        ];

        $db->createCommand('SET FOREIGN_KEY_CHECKS = 0')->execute();
        try {
            foreach ($tables as $table) {
                $this->dropEmptyOrArchiveTable($table);
            }
        } finally {
            $db->createCommand('SET FOREIGN_KEY_CHECKS = 1')->execute();
        }

        return true;
    }

    public function down(): bool
    {
        echo "Removed storage, device and call tables cannot be restored automatically.\n";
        return false;
    }

    /**
     * Never deletes rows from production: empty obsolete tables are dropped,
     * non-empty tables are renamed to a backup so their data stays intact.
     */
    private function dropEmptyOrArchiveTable(string $table): void
    {
        $schema = $this->db->getSchema()->getTableSchema('{{%' . $table . '}}', true);
        if ($schema === null) {
            return;
        }

        $rawName = (string)$schema->name;
        $rows = (int)(new \yii\db\Query())->from($schema->fullName)->count('*', $this->db);
        if ($rows === 0) {
            $this->dropTable('{{%' . $table . '}}');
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
}
