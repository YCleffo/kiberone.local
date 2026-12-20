<?php

use console\components\RecoverableTableMigration;

final class m261216_120000_create_student_login_links extends RecoverableTableMigration
{
    public function up(): bool
    {
        $this->ensureTable('{{%student_login_links}}', [
            'id' => $this->primaryKey(),
            'student_id' => $this->integer()->notNull(),
            'token_hash' => $this->string(64)->notNull(),
            'created_by' => $this->integer()->null(),
            'created_at' => $this->dateTime()->notNull(),
            'expires_at' => $this->dateTime()->notNull(),
            'used_at' => $this->dateTime()->null(),
            'revoked_at' => $this->dateTime()->null(),
            'used_ip' => $this->string(45)->null(),
            'used_user_agent' => $this->string(255)->null(),
        ], [
            'ux_student_login_links_token_hash' => [['token_hash'], true],
            'idx_student_login_links_student_created' => [['student_id', 'created_at'], false],
        ], [
            'fk_student_login_links_student' => ['student_id', '{{%users}}', 'id', 'CASCADE', 'CASCADE'],
            'fk_student_login_links_created_by' => ['created_by', '{{%admins}}', 'id', 'SET NULL', 'CASCADE'],
        ]);

        return true;
    }

    public function down(): bool
    {
        if ($this->db->getSchema()->getTableSchema('{{%student_login_links}}', true) === null) {
            return true;
        }
        $this->dropTable('{{%student_login_links}}');

        return true;
    }
}
