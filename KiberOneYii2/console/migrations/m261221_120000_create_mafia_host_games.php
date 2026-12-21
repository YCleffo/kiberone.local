<?php

use console\components\RecoverableTableMigration;

final class m261221_120000_create_mafia_host_games extends RecoverableTableMigration
{
    public function up(): bool
    {
        $this->ensureTable('{{%mafia_host_games}}', [
            'host_id' => $this->primaryKey(),
            'game_key' => $this->char(32)->notNull(),
            'revision' => $this->integer()->unsigned()->notNull()->defaultValue(1),
            'state_json' => $this->json()->notNull(),
            'updated_at' => $this->dateTime()->notNull(),
        ], [], [
            'fk_mafia_host_games_host' => ['host_id', '{{%admins}}', 'id', 'CASCADE', 'CASCADE'],
        ], ['host_id']);
        return true;
    }

    public function down(): bool
    {
        if ($this->db->schema->getTableSchema('{{%mafia_host_games}}', true) !== null) {
            $this->dropTable('{{%mafia_host_games}}');
        }
        return true;
    }
}
