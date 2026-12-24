<?php

use yii\db\Migration;

final class m261222_130200_create_mutation_inbox_and_outbox extends Migration
{
    public function up(): bool
    {
        if (!isset($this->db->schema->getTableSchema('{{%message}}', true)->columns['client_request_hash'])) {
            $this->addColumn('{{%message}}', 'client_request_hash', $this->char(64)->null());
        }
        if ($this->db->schema->getTableSchema('{{%api_inbox}}', true) === null) {
            $this->createTable('{{%api_inbox}}', [
                'id' => $this->bigPrimaryKey()->unsigned(),
                'actor_type' => $this->string(24)->notNull(),
                'actor_id' => $this->bigInteger()->unsigned()->notNull(),
                'operation' => $this->string(64)->notNull(),
                'request_key' => $this->string(64)->notNull(),
                'request_hash' => $this->char(64)->notNull(),
                'result_json' => $this->text()->notNull(),
                'completed_at' => $this->dateTime()->notNull(),
                'expires_at' => $this->dateTime()->notNull(),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $this->createIndex('uq_api_inbox_request', '{{%api_inbox}}', ['actor_type', 'actor_id', 'operation', 'request_key'], true);
            $this->createIndex('idx_api_inbox_expires', '{{%api_inbox}}', 'expires_at');
        }
        if ($this->db->schema->getTableSchema('{{%outbox_event}}', true) === null) {
            $this->createTable('{{%outbox_event}}', [
                'id' => $this->bigPrimaryKey()->unsigned(),
                'event_type' => $this->string(64)->notNull(),
                'actor_type' => $this->string(24)->notNull(),
                'actor_id' => $this->bigInteger()->unsigned()->notNull(),
                'subject_type' => $this->string(64)->notNull(),
                'subject_id' => $this->string(128)->notNull(),
                'event_json' => $this->text()->notNull(),
                'created_at' => $this->dateTime(6)->notNull(),
                'available_at' => $this->dateTime()->notNull(),
                'delivered_at' => $this->dateTime()->null(),
                'attempts' => $this->integer()->unsigned()->notNull()->defaultValue(0),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $this->createIndex('idx_outbox_pending', '{{%outbox_event}}', ['delivered_at', 'available_at', 'id']);
        }
        return true;
    }

    public function down(): bool
    {
        return false;
    }
}
