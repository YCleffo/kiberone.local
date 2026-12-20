<?php

use console\components\RecoverableTableMigration;

final class m261220_160000_create_cps_results extends RecoverableTableMigration
{
    public function up(): bool
    {
        $this->ensureTable('{{%cps_results}}', [
            'id' => $this->primaryKey(),
            'student_id' => $this->integer()->null(),
            'admin_id' => $this->integer()->null(),
            'attempt_id' => $this->string(32)->notNull(),
            'mode' => $this->string(12)->notNull(),
            'target' => $this->integer()->notNull(),
            'clicks' => $this->integer()->notNull(),
            'elapsed_ms' => $this->integer()->notNull(),
            'created_at' => $this->dateTime()->notNull(),
        ], [
            'uq_cps_results_attempt' => [['attempt_id'], true],
            'idx_cps_results_student' => [['student_id', 'mode', 'target'], false],
            'idx_cps_results_admin' => [['admin_id', 'mode', 'target'], false],
        ], [
            'fk_cps_results_student' => ['student_id', '{{%users}}', 'id', 'CASCADE', 'CASCADE'],
            'fk_cps_results_admin' => ['admin_id', '{{%admins}}', 'id', 'CASCADE', 'CASCADE'],
        ]);
        return true;
    }

    public function down(): bool
    {
        if ($this->db->getSchema()->getTableSchema('{{%cps_results}}', true) !== null) {
            $this->dropTable('{{%cps_results}}');
        }
        return true;
    }
}
