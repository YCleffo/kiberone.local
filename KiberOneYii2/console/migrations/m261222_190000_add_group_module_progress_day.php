<?php

use yii\db\Migration;

/**
 * День занятия, за который модулю последний раз засчитан пройденный урок:
 * прогресс растёт один раз в день, повторные сохранения в тот же день
 * прогресс не увеличивают.
 */
class m261222_190000_add_group_module_progress_day extends Migration
{
    public function up()
    {
        $this->addColumn(
            '{{%group_modules}}',
            'last_progress_day',
            $this->date()->null()->after('status')->comment('День занятия, за который засчитан следующий пройденный урок')
        );

        return true;
    }

    public function down()
    {
        $this->dropColumn('{{%group_modules}}', 'last_progress_day');

        return true;
    }
}