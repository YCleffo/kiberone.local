<?php

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * This is the model class for table "typing_records".
 *
 * @property int $id
 * @property int $attendance_id
 * @property int $trainer_id
 * @property string|null $typing_time
 * @property string|null $typing_speed
 * @property string|null $typing_accuracy
 * @property string|null $typing_typed
 * @property string|null $typed_word
 * @property int|null $created_by_staff_id
 * @property int|null $updated_by_staff_id
 * @property string|null $created_at
 * @property string|null $updated_at
 *
 * @property Attendance $attendance
 * @property Trainers $trainer
 * @property Admins|null $createdByStaff
 * @property Admins|null $updatedByStaff
 */
class TypingRecords extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'typing_records';
    }

    public function rules(): array
    {
        return [
            [['attendance_id', 'trainer_id'], 'required'],
            [['attendance_id', 'trainer_id', 'created_by_staff_id', 'updated_by_staff_id'], 'integer'],
            [['typing_time', 'typing_speed', 'typing_accuracy', 'typing_typed', 'typed_word'], 'string', 'max' => 255],
            [['created_at', 'updated_at'], 'safe'],
            [['attendance_id'], 'exist', 'skipOnError' => true, 'targetClass' => Attendance::class, 'targetAttribute' => ['attendance_id' => 'id']],
            [['trainer_id'], 'exist', 'skipOnError' => true, 'targetClass' => Trainers::class, 'targetAttribute' => ['trainer_id' => 'id']],
            [['created_by_staff_id'], 'exist', 'skipOnError' => true, 'targetClass' => Admins::class, 'targetAttribute' => ['created_by_staff_id' => 'id']],
            [['updated_by_staff_id'], 'exist', 'skipOnError' => true, 'targetClass' => Admins::class, 'targetAttribute' => ['updated_by_staff_id' => 'id']],
            [['attendance_id', 'trainer_id'], 'unique', 'targetAttribute' => ['attendance_id', 'trainer_id']],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ID',
            'attendance_id' => 'Посещаемость',
            'trainer_id' => 'Тренажер',
            'typing_time' => 'Время',
            'typing_speed' => 'Скорость',
            'typing_accuracy' => 'Точность',
            'typing_typed' => 'Набрано',
            'typed_word' => 'Слово',
            'created_by_staff_id' => 'Создал',
            'updated_by_staff_id' => 'Обновил',
            'created_at' => 'Создано',
            'updated_at' => 'Обновлено',
        ];
    }

    public function getAttendance(): ActiveQuery
    {
        return $this->hasOne(Attendance::class, ['id' => 'attendance_id']);
    }

    public function getTrainer(): ActiveQuery
    {
        return $this->hasOne(Trainers::class, ['id' => 'trainer_id']);
    }

    public function getCreatedByStaff(): ActiveQuery
    {
        return $this->hasOne(Admins::class, ['id' => 'created_by_staff_id']);
    }

    public function getUpdatedByStaff(): ActiveQuery
    {
        return $this->hasOne(Admins::class, ['id' => 'updated_by_staff_id']);
    }
}
