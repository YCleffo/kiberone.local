<?php

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * This is the model class for table "homework_assignments".
 *
 * @property int $id
 * @property int $homework_id
 * @property int $student_id
 * @property string $assigned_at
 * @property string $created_at
 *
 * @property Homework $homework
 * @property Users $student
 * @property HomeworkSubmission|null $submission
 */
class HomeworkAssignment extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'homework_assignments';
    }

    public function rules(): array
    {
        return [
            [['homework_id', 'student_id'], 'required'],
            [['homework_id', 'student_id'], 'integer'],
            [['assigned_at', 'created_at'], 'safe'],
            [['homework_id', 'student_id'], 'unique', 'targetAttribute' => ['homework_id', 'student_id']],
            [['homework_id'], 'exist', 'skipOnError' => true, 'targetClass' => Homework::class, 'targetAttribute' => ['homework_id' => 'id']],
            [['student_id'], 'exist', 'skipOnError' => true, 'targetClass' => Users::class, 'targetAttribute' => ['student_id' => 'id']],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ID',
            'homework_id' => 'Домашнее задание',
            'student_id' => 'Ученик',
            'assigned_at' => 'Дата назначения',
            'created_at' => 'Создано',
        ];
    }

    public function getHomework(): ActiveQuery
    {
        return $this->hasOne(Homework::class, ['id' => 'homework_id']);
    }

    public function getStudent(): ActiveQuery
    {
        return $this->hasOne(Users::class, ['id' => 'student_id']);
    }

    public function getSubmission(): ActiveQuery
    {
        return $this->hasOne(HomeworkSubmission::class, ['homework_assignment_id' => 'id']);
    }
}
