<?php

use yii\db\Migration;
use yii\db\Query;
use yii\helpers\ArrayHelper;

/**
 * Целостность переписи киберонов: внешние ключи на ученика (ON DELETE CASCADE)
 * и сотрудника (ON DELETE SET NULL), индекс по конвенции idx_*.
 * Строки-сироты удаляются до навешивания ключей.
 */
final class m261225_120000_cyberon_recalibration_integrity extends Migration
{
    public function safeUp(): bool
    {
        $table = '{{%cyberon_recalibration}}';
        $schema = $this->db->getSchema();
        if ($schema->getTableSchema($table, true) === null) {
            // Таблицу создаёт m261224_220000_cyberon_recalibration; без неё делать нечего.
            return true;
        }

        // Сироты помешали бы добавлению FK: ученик или сотрудник удалены, записи остались.
        $this->db->createCommand()->delete($table, [
            'not in', 'student_id', (new Query())->select('id')->from('{{%users}}'),
        ])->execute();
        $this->db->createCommand()->delete($table, [
            'and',
            ['not', ['created_by_staff_id' => null]],
            ['not in', 'created_by_staff_id', (new Query())->select('id')->from('{{%admins}}')],
        ])->execute();

        // Конвенция имён индексов — idx_*.
        $indexes = ArrayHelper::index($schema->getTableIndexes($table, true), 'name');
        if (!isset($indexes['idx_cyberon_recalibration_student']) && isset($indexes['idx-cyberon_recalibration-student'])) {
            $this->db->createCommand(sprintf(
                'ALTER TABLE %s RENAME INDEX `idx-cyberon_recalibration-student` TO `idx_cyberon_recalibration_student`',
                $schema->quoteTableName($table)
            ))->execute();
        }

        $foreignKeys = ArrayHelper::index($schema->getTableForeignKeys($table, true), 'name');
        if (!isset($foreignKeys['fk_cyberon_recalibration_student'])) {
            $this->addForeignKey('fk_cyberon_recalibration_student', $table, 'student_id', '{{%users}}', 'id', 'CASCADE', 'CASCADE');
        }
        if (!isset($foreignKeys['fk_cyberon_recalibration_staff'])) {
            $this->addForeignKey('fk_cyberon_recalibration_staff', $table, 'created_by_staff_id', '{{%admins}}', 'id', 'SET NULL', 'NO ACTION');
        }

        return true;
    }

    public function safeDown(): bool
    {
        $table = '{{%cyberon_recalibration}}';
        $schema = $this->db->getSchema();
        if ($schema->getTableSchema($table, true) === null) {
            return true;
        }

        $foreignKeys = ArrayHelper::index($schema->getTableForeignKeys($table, true), 'name');
        foreach (['fk_cyberon_recalibration_staff', 'fk_cyberon_recalibration_student'] as $name) {
            if (isset($foreignKeys[$name])) {
                $this->dropForeignKey($name, $table);
            }
        }

        $indexes = ArrayHelper::index($schema->getTableIndexes($table, true), 'name');
        if (isset($indexes['idx_cyberon_recalibration_student'])) {
            $this->db->createCommand(sprintf(
                'ALTER TABLE %s RENAME INDEX `idx_cyberon_recalibration_student` TO `idx-cyberon_recalibration-student`',
                $schema->quoteTableName($table)
            ))->execute();
        }

        return true;
    }
}