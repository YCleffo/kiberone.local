<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "trainer_notes".
 *
 * @property int $id
 * @property int $student_id
 * @property int $group_id
 * @property string $date
 * @property string|null $note
 * @property int $admin_id кто написал заметку (тренер/админ)
 * @property string|null $created_at
 * @property string|null $updated_at
 *
 * @property Admins $admin
 * @property Groups $group
 * @property Users $student
 */
class TrainerNotes extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName(): string
    {
        return 'trainer_notes';
    }

    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['student_id', 'group_id', 'date', 'admin_id'], 'required'],
            [['student_id', 'group_id', 'admin_id'], 'integer'],
            [['date', 'created_at', 'updated_at'], 'safe'],
            [['note'], 'string'],
            [['student_id', 'group_id', 'date'], 'unique', 'targetAttribute' => ['student_id', 'group_id', 'date']],
            [['student_id'], 'exist', 'skipOnError' => true, 'targetClass' => Users::class, 'targetAttribute' => ['student_id' => 'id']],
            [['group_id'], 'exist', 'skipOnError' => true, 'targetClass' => Groups::class, 'targetAttribute' => ['group_id' => 'id']],
            [['admin_id'], 'exist', 'skipOnError' => true, 'targetClass' => Admins::class, 'targetAttribute' => ['admin_id' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels(): array
    {
        return [
            'id'         => 'ID',
            'student_id' => 'Ученик',
            'group_id'   => 'Группа',
            'date'       => 'Дата занятия',
            'note'       => 'Заметка',
            'admin_id'   => 'Тьютор',
            'created_at' => 'Создана',
            'updated_at' => 'Обновлена',
        ];
    }

    /**
     * Gets query for [[Admin]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getAdmin()
    {
        return $this->hasOne(Admins::class, ['id' => 'admin_id']);
    }

    /**
     * Gets query for [[Group]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getGroup()
    {
        return $this->hasOne(Groups::class, ['id' => 'group_id']);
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
