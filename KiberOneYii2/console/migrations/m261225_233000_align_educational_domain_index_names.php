<?php

use yii\db\Migration;
use yii\helpers\ArrayHelper;

/**
 * Выравнивание имён индексов и FK образовательного домена с baseline
 * (console/schema/kiberone_baseline.sql и SchemaCheckService):
 * m260918_230000_refactor_educational_domain создал имена
 * uq_lessons_group_module_number / uq_homework_submissions_assignment /
 * fk_homework_submissions_assignment, тогда как baseline ожидает
 * uq_lessons_module_number / uq_homework_submission_assignment /
 * fk_hw_submissions_assignment.
 *
 * Переименование идемпотентно: если имя baseline уже присутствует, а старое
 * имя отсутствует — действие пропускается (повторный прогон безопасен).
 */
final class m261225_233000_align_educational_domain_index_names extends Migration
{
    public function safeUp(): bool
    {
        $this->renameIndex('{{%lessons}}', 'uq_lessons_group_module_number', 'uq_lessons_module_number');
        $this->renameIndex('{{%homework_submissions}}', 'uq_homework_submissions_assignment', 'uq_homework_submission_assignment');
        $this->renameForeignKey(
            '{{%homework_submissions}}',
            'fk_homework_submissions_assignment',
            'fk_hw_submissions_assignment',
            'homework_assignment_id',
            '{{%homework_assignments}}',
            'id'
        );

        return true;
    }

    public function safeDown(): bool
    {
        $this->renameIndex('{{%lessons}}', 'uq_lessons_module_number', 'uq_lessons_group_module_number');
        $this->renameIndex('{{%homework_submissions}}', 'uq_homework_submission_assignment', 'uq_homework_submissions_assignment');
        $this->renameForeignKey(
            '{{%homework_submissions}}',
            'fk_hw_submissions_assignment',
            'fk_homework_submissions_assignment',
            'homework_assignment_id',
            '{{%homework_assignments}}',
            'id'
        );

        return true;
    }

    /**
     * Переименовывает индекс, только если старое имя существует, а имя baseline — нет.
     */
    private function renameIndex(string $table, string $oldName, string $newName): void
    {
        $schema = $this->db->getSchema();
        if ($schema->getTableSchema($table, true) === null) {
            return;
        }

        $indexes = ArrayHelper::index($schema->getTableIndexes($table, true), 'name');
        if (isset($indexes[$newName]) || !isset($indexes[$oldName])) {
            return;
        }

        $this->db->createCommand(sprintf(
            'ALTER TABLE %s RENAME INDEX `%s` TO `%s`',
            $schema->quoteTableName($table),
            $oldName,
            $newName
        ))->execute();
    }

    /**
     * Переименовывает внешний ключ (drop + add, т.к. MySQL не поддерживает
     * RENAME FOREIGN KEY), только если старое имя существует, а имя baseline — нет.
     */
    private function renameForeignKey(
        string $table,
        string $oldName,
        string $newName,
        string $column,
        string $refTable,
        string $refColumn
    ): void {
        $schema = $this->db->getSchema();
        if ($schema->getTableSchema($table, true) === null) {
            return;
        }

        $foreignKeys = ArrayHelper::index($schema->getTableForeignKeys($table, true), 'name');
        if (isset($foreignKeys[$newName]) || !isset($foreignKeys[$oldName])) {
            return;
        }

        $this->dropForeignKey($oldName, $table);
        $this->addForeignKey($newName, $table, $column, $refTable, $refColumn, 'CASCADE', 'CASCADE');
    }
}