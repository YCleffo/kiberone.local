<?php

use yii\db\Migration;
use yii\helpers\ArrayHelper;

final class m261222_130000_add_message_client_id extends Migration
{
    public function up(): bool
    {
        $table = '{{%message}}';
        $schema = $this->db->getSchema();
        if (!isset($schema->getTableSchema($table, true)->columns['client_message_id'])) {
            $this->addColumn($table, 'client_message_id', $this->string(64)->null());
        }
        $indexes = ArrayHelper::index($schema->getTableIndexes($table, true), 'name');
        if (!isset($indexes['uq_message_client_id'])) {
            $this->createIndex('uq_message_client_id', $table, ['chat_id', 'sender_id', 'client_message_id'], true);
        }
        return true;
    }

    public function down(): bool
    {
        return false;
    }
}
