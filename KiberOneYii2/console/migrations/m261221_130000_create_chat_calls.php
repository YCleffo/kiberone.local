<?php

use console\components\RecoverableTableMigration;

final class m261221_130000_create_chat_calls extends RecoverableTableMigration
{
    public function up(): bool
    {
        $this->ensureTable('{{%chat_call}}', [
            'id' => $this->primaryKey(),
            'chat_id' => $this->integer()->notNull(),
            'caller_id' => $this->bigInteger()->notNull(),
            'callee_id' => $this->bigInteger()->notNull(),
            'caller_client' => $this->char(32)->notNull(),
            'callee_client' => $this->char(32),
            'kind' => $this->string(8)->notNull(),
            'state' => $this->string(16)->notNull(),
            'created_at' => $this->integer()->unsigned()->notNull(),
            'caller_seen' => $this->integer()->unsigned()->notNull(),
            'callee_seen' => $this->integer()->unsigned()->notNull(),
            'ended_at' => $this->integer()->unsigned(),
        ], ['idx_chat_call_ended' => [['ended_at'], false]], [
            'fk_chat_call_chat' => ['chat_id', '{{%chat}}', 'id', 'CASCADE', 'CASCADE'],
        ], ['id']);
        $this->ensureTable('{{%chat_call_slot}}', [
            'user_id' => $this->bigInteger()->notNull()->append('PRIMARY KEY'),
            'call_id' => $this->integer()->notNull(),
        ], ['idx_call_slot_call' => [['call_id'], false]], [
            'fk_call_slot_call' => ['call_id', '{{%chat_call}}', 'id', 'CASCADE', 'CASCADE'],
        ], ['user_id']);
        $this->ensureTable('{{%chat_call_signal}}', [
            'id' => $this->primaryKey(),
            'call_id' => $this->integer()->notNull(),
            'sender_id' => $this->bigInteger()->notNull(),
            'signal_key' => $this->char(32)->notNull(),
            'kind' => $this->string(16)->notNull(),
            'payload' => $this->text()->notNull(),
        ], ['idx_call_signal_delivery' => [['call_id', 'id'], false], 'uq_call_signal_key' => [['call_id', 'sender_id', 'signal_key'], true]], [
            'fk_call_signal_call' => ['call_id', '{{%chat_call}}', 'id', 'CASCADE', 'CASCADE'],
        ], ['id']);
        return true;
    }

    public function down(): bool
    {
        $this->dropTable('{{%chat_call_signal}}');
        $this->dropTable('{{%chat_call_slot}}');
        $this->dropTable('{{%chat_call}}');
        return true;
    }
}
