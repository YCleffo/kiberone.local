<?php

use console\components\RecoverableTableMigration;

/** Persistent, group-scoped Mafia games used by the Yii2 polling API. */
final class m261220_140000_create_mafia_games extends RecoverableTableMigration
{
    public function up(): bool
    {
        $this->ensureTable('{{%mafia_games}}', [
            'id' => $this->primaryKey(),
            'group_id' => $this->integer()->notNull(),
            'host_id' => $this->integer()->notNull(),
            'game_key' => $this->char(32)->notNull(),
            'revision' => $this->integer()->unsigned()->notNull()->defaultValue(1),
            'state_json' => $this->json()->notNull(),
            'created_at' => $this->dateTime()->notNull(),
            'updated_at' => $this->dateTime()->notNull(),
        ], [
            'uq_mafia_games_group' => [['group_id'], true],
            'idx_mafia_games_host' => [['host_id'], false],
        ], [
            'fk_mafia_games_group' => ['group_id', '{{%groups}}', 'id', 'CASCADE', 'CASCADE'],
            'fk_mafia_games_host' => ['host_id', '{{%admins}}', 'id', 'CASCADE', 'CASCADE'],
        ]);
        return true;
    }

    public function down(): bool
    {
        if ($this->db->schema->getTableSchema('{{%mafia_games}}', true) !== null) {
            $this->dropTable('{{%mafia_games}}');
        }
        return true;
    }
}
