<?php

use yii\db\Migration;

final class m261216_120000_create_student_login_links extends Migration
{
    public function up(): bool
    {
        if ($this->db->getSchema()->getTableSchema('{{%student_login_links}}', true) !== null) {
            return true;
        }

        $this->createTable('{{%student_login_links}}', [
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
        ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');

        $this->createIndex(
            'ux_student_login_links_token_hash',
            '{{%student_login_links}}',
            'token_hash',
            true
        );
        $this->createIndex(
            'idx_student_login_links_student_created',
            '{{%student_login_links}}',
            ['student_id', 'created_at']
        );
        $this->addForeignKey(
            'fk_student_login_links_student',
            '{{%student_login_links}}',
            'student_id',
            '{{%users}}',
            'id',
            'CASCADE',
            'CASCADE'
        );
        $this->addForeignKey(
            'fk_student_login_links_created_by',
            '{{%student_login_links}}',
            'created_by',
            '{{%admins}}',
            'id',
            'SET NULL',
            'CASCADE'
        );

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
