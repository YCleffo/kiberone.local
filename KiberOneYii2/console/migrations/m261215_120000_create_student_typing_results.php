<?php

use console\components\RecoverableTableMigration;

final class m261215_120000_create_student_typing_results extends RecoverableTableMigration
{
    public function up(): bool
    {
        $this->ensureTable('{{%student_typing_results}}', [
            'id' => $this->primaryKey(),
            'student_id' => $this->integer()->notNull(),
            'practice_date' => $this->date()->notNull(),
            'wpm' => $this->decimal(6, 2)->notNull()->defaultValue(0),
            'raw_wpm' => $this->decimal(6, 2)->notNull()->defaultValue(0),
            'accuracy' => $this->decimal(5, 2)->notNull()->defaultValue(0),
            'consistency' => $this->decimal(5, 2)->notNull()->defaultValue(0),
            'errors' => $this->integer()->notNull()->defaultValue(0),
            'corrections' => $this->integer()->notNull()->defaultValue(0),
            'elapsed_ms' => $this->integer()->notNull()->defaultValue(0),
            'mode' => $this->string(32)->notNull()->defaultValue('time'),
            'language' => $this->string(8)->notNull()->defaultValue('en'),
            'words' => $this->integer()->notNull()->defaultValue(0),
            'chars' => $this->integer()->notNull()->defaultValue(0),
            'wpm_samples' => $this->json()->null(),
            'created_at' => $this->dateTime()->notNull(),
        ], [
            'idx_student_typing_results_student_date' => [['student_id', 'practice_date'], false],
            'idx_student_typing_results_created' => [['student_id', 'created_at'], false],
        ], [
            'fk_student_typing_results_student' => ['student_id', '{{%users}}', 'id', 'CASCADE', 'CASCADE'],
        ]);

        return true;
    }

    public function down(): bool
    {
        if ($this->db->getSchema()->getTableSchema('{{%student_typing_results}}', true) === null) {
            return true;
        }
        $this->dropTable('{{%student_typing_results}}');

        return true;
    }
}
