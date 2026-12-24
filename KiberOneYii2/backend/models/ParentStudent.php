<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "parent_student".
 *
 * @property int $id
 * @property int $parent_id
 * @property int $student_id
 * @property string|null $relation
 *
 * @property Parents $parent
 * @property Users $student
 */
class ParentStudent extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName(): string
    {
        return 'parent_student';
    }

    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['parent_id', 'student_id'], 'required'],
            [['parent_id', 'student_id'], 'integer'],
            [['relation'], 'string'],
            [['relation'], 'in', 'range' => ['мама', 'папа', 'бабушка', 'дедушка', 'опекун'], 'allowArray' => false],
            [['parent_id', 'student_id'], 'unique', 'targetAttribute' => ['parent_id', 'student_id']],
            [['parent_id'], 'exist', 'skipOnError' => true, 'targetClass' => Parents::class, 'targetAttribute' => ['parent_id' => 'id']],
            [['student_id'], 'exist', 'skipOnError' => true, 'targetClass' => Users::class, 'targetAttribute' => ['student_id' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels(): array
    {
        return [
            'id'         => 'ИД',
            'parent_id'  => 'Родитель',
            'student_id' => 'Ученик',
            'relation'   => 'Степень родства',
        ];
    }

    /**
     * Gets query for [[Parent]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getParent()
    {
        return $this->hasOne(Parents::class, ['id' => 'parent_id']);
    }

    /**
     * Gets query for [[Student]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getStudent()
    {
        return $this->hasOne(Users::class, ['id' => 'student_id']);
    }
}
