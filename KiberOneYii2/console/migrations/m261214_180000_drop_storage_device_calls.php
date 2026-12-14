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
                if ($schema->getTableSchema('{{%' . $table . '}}', true) !== null) {
                    $this->dropTable('{{%' . $table . '}}');
                }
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
}
