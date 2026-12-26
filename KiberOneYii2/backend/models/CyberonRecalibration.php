<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * Перепись киберонов ученика: последняя запись задаёт баланс,
 * с которого заново считается начисление за занятия.
 *
 * @property int $id
 * @property int $student_id
 * @property int $cyberon
 * @property int|null $created_by_staff_id
 * @property string $created_at
 */
class CyberonRecalibration extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%cyberon_recalibration}}';
    }

    public function rules(): array
    {
        return [
            [['student_id', 'cyberon'], 'required'],
            [['student_id', 'cyberon', 'created_by_staff_id'], 'integer'],
            [['cyberon'], 'integer', 'min' => 0, 'max' => 2147483647],
            [['student_id'], 'exist', 'skipOnError' => true, 'targetClass' => Users::class, 'targetAttribute' => ['student_id' => 'id']],
            [['created_at'], 'safe'],
            // Момент переписи хранится как строка 'Y-m-d H:i:s' (19 символов).
            [['created_at'], 'string', 'max' => 19],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'student_id' => 'Ученик',
            'cyberon' => 'Кибероны',
            'created_by_staff_id' => 'Сотрудник',
            'created_at' => 'Дата переписи',
        ];
    }
}