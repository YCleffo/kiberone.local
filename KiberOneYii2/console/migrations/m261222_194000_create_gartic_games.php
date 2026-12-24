<?php

use console\components\RecoverableTableMigration;

/**
 * Таблицы игры Gartic Phone (рисовалка-передача): комнаты, участники и сетка
 * заданий (раунд × шаг write/draw/guess). Состояние синхронизируется поллингом REST.
 */
final class m261222_194000_create_gartic_games extends RecoverableTableMigration
{
    public function up(): bool
    {
        $this->ensureTable('{{%gartic_games}}', [
            'id' => $this->primaryKey(),
            'mode' => $this->string(32)->notNull(),
            'status' => $this->string(16)->notNull()->defaultValue('lobby'),
            'is_open' => $this->boolean()->notNull()->defaultValue(0),
            'host_actor_type' => $this->string(16)->notNull(),
            'host_actor_id' => $this->integer()->notNull(),
            'current_step' => $this->integer()->notNull()->defaultValue(0),
            'created_at' => $this->dateTime()->notNull(),
            'started_at' => $this->dateTime()->null(),
            'finished_at' => $this->dateTime()->null(),
            'updated_at' => $this->dateTime()->notNull(),
        ], [
            'idx_gartic_games_status' => [['status'], false],
        ], []);

        $this->ensureTable('{{%gartic_players}}', [
            'id' => $this->primaryKey(),
            'game_id' => $this->integer()->notNull(),
            'actor_type' => $this->string(16)->notNull(),
            'actor_id' => $this->integer()->notNull(),
            'seat' => $this->integer()->notNull(),
            'score' => $this->integer()->notNull()->defaultValue(0),
            'joined_at' => $this->dateTime()->notNull(),
            'left_at' => $this->dateTime()->null(),
        ], [
            'uq_gartic_players_game_actor' => [['game_id', 'actor_type', 'actor_id'], true],
            'idx_gartic_players_game' => [['game_id', 'seat'], false],
        ], [
            'fk_gartic_players_game' => ['game_id', '{{%gartic_games}}', 'id', 'CASCADE', 'CASCADE'],
        ]);

        $this->ensureTable('{{%gartic_tasks}}', [
            'id' => $this->primaryKey(),
            'game_id' => $this->integer()->notNull(),
            'round_no' => $this->integer()->notNull(),
            'step_no' => $this->integer()->notNull(),
            'type' => $this->string(8)->notNull(),
            'actor_type' => $this->string(16)->notNull(),
            'actor_id' => $this->integer()->notNull(),
            'input_text' => $this->text()->null(),
            'input_drawing' => $this->text()->null(),
            'output_text' => $this->text()->null(),
            'output_drawing' => $this->text()->null(),
            'status' => $this->string(12)->notNull()->defaultValue('pending'),
            'step_started_at' => $this->dateTime()->null(),
            'deadline_at' => $this->dateTime()->null(),
            'completed_at' => $this->dateTime()->null(),
            'created_at' => $this->dateTime()->notNull(),
        ], [
            'idx_gartic_tasks_game_step' => [['game_id', 'step_no', 'status'], false],
            'idx_gartic_tasks_actor' => [['actor_type', 'actor_id', 'status'], false],
        ], [
            'fk_gartic_tasks_game' => ['game_id', '{{%gartic_games}}', 'id', 'CASCADE', 'CASCADE'],
        ]);

        return true;
    }

    public function down(): bool
    {
        foreach (['{{%gartic_tasks}}', '{{%gartic_players}}', '{{%gartic_games}}'] as $table) {
            if ($this->db->schema->getTableSchema($table, true) !== null) {
                $this->dropTable($table);
            }
        }
        return true;
    }
}