<?php

use yii\db\Migration;
use yii\helpers\ArrayHelper;

final class m261222_130100_add_typing_attempt_id extends Migration
{
    public function up(): bool
    {
        $table = '{{%student_typing_results}}';
        $schema = $this->db->getSchema();
        if (!isset($schema->getTableSchema($table, true)->columns['attempt_id'])) {
            $this->addColumn($table, 'attempt_id', $this->string(64)->null());
        }
        if (!isset($schema->getTableSchema($table, true)->columns['attempt_hash'])) {
            $this->addColumn($table, 'attempt_hash', $this->string(64)->null());
        }
        $indexes = ArrayHelper::index($schema->getTableIndexes($table, true), 'name');
        if (!isset($indexes['uq_student_typing_attempt'])) {
            $this->createIndex('uq_student_typing_attempt', $table, ['student_id', 'attempt_id'], true);
        }
        return true;
    }

    public function down(): bool
    {
        return false;
    }
}
