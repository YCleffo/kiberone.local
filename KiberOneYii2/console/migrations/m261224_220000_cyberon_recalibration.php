<?php

use yii\db\Migration;

/**
 * Перепись киберонов: записи посещаемости теряют вес в балансе,
 * но остаются в истории; актуальный баланс задаёт последняя перепись.
 */
class m261224_220000_cyberon_recalibration extends Migration
{
    public function safeUp(): bool
    {
        $this->addColumn(
            '{{%attendance}}',
            'counts_in_balance',
            $this->boolean()->notNull()->defaultValue(1)->after('cyberon')
        );

        $this->createTable('{{%cyberon_recalibration}}', [
            'id' => $this->primaryKey(),
            'student_id' => $this->integer()->notNull(),
            'cyberon' => $this->integer()->notNull(),
            'created_by_staff_id' => $this->integer(),
            'created_at' => $this->datetime()->notNull(),
        ]);
        $this->createIndex('idx-cyberon_recalibration-student', '{{%cyberon_recalibration}}', 'student_id');

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropIndex('idx-cyberon_recalibration-student', '{{%cyberon_recalibration}}');
        $this->dropTable('{{%cyberon_recalibration}}');
        $this->dropColumn('{{%attendance}}', 'counts_in_balance');

        return true;
    }
}