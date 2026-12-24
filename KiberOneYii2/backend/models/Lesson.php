<?php

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * This is the model class for table "lessons".
 *
 * @property int $id
 * @property int $group_module_id
 * @property int $lesson_number
 * @property string $starts_at
 * @property string|null $ends_at
 * @property int|null $tutor_id
 * @property string $status
 * @property string $created_at
 * @property string $updated_at
 *
 * @property GroupModule $groupModule
 * @property Groups|null $group
 * @property Admins|null $tutor
 * @property Attendance[] $attendance
 * @property Homework[] $homeworks
 * @property-read int|null $groupId
 */
class Lesson extends ActiveRecord
{
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public static function tableName(): string
    {
        return 'lessons';
    }

    public function rules(): array
    {
        return [
            [['group_module_id', 'starts_at'], 'required'],
            [['group_module_id', 'lesson_number', 'tutor_id'], 'integer'],
            [['lesson_number'], 'default', 'value' => null],
            [['status'], 'string'],
            [['status'], 'in', 'range' => [self::STATUS_SCHEDULED, self::STATUS_COMPLETED, self::STATUS_CANCELLED]],
            [['status'], 'default', 'value' => self::STATUS_SCHEDULED],
            [['starts_at', 'ends_at', 'created_at', 'updated_at'], 'safe'],
            [['group_module_id'], 'exist', 'skipOnError' => true, 'targetClass' => GroupModule::class, 'targetAttribute' => ['group_module_id' => 'id']],
            [['tutor_id'], 'exist', 'skipOnError' => true, 'targetClass' => Admins::class, 'targetAttribute' => ['tutor_id' => 'id']],
            [['group_module_id', 'lesson_number'], 'unique', 'targetAttribute' => ['group_module_id', 'lesson_number']],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'group_module_id' => 'Модуль группы',
            'group_id' => 'Группа',
            'lesson_number' => 'Номер занятия',
            'starts_at' => 'Начало занятия',
            'ends_at' => 'Окончание занятия',
            'tutor_id' => 'Тьютор',
            'status' => 'Статус',
            'created_at' => 'Создано',
            'updated_at' => 'Обновлено',
        ];
    }

    /**
     * @param bool $insert
     */
    public function beforeSave($insert): bool
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }

        if ($insert && (empty($this->lesson_number) || $this->lesson_number <= 0)) {
            $this->lesson_number = static::nextLessonNumber((int)$this->group_module_id);
        }

        return true;
    }

    public static function nextLessonNumber(int $groupModuleId): int
    {
        $max = (int)static::find()
            ->where(['group_module_id' => $groupModuleId])
            ->max('lesson_number');

        return $max + 1;
    }

    public function getGroupModule(): ActiveQuery
    {
        return $this->hasOne(GroupModule::class, ['id' => 'group_module_id']);
    }

    public function getGroup(): ActiveQuery
    {
        return $this->hasOne(Groups::class, ['id' => 'group_id'])->via('groupModule');
    }

    public function getGroupId(): ?int
    {
        return $this->groupModule ? (int)$this->groupModule->group_id : null;
    }

    public function getTutor(): ActiveQuery
    {
        return $this->hasOne(Admins::class, ['id' => 'tutor_id']);
    }

    public function getAttendance(): ActiveQuery
    {
        return $this->hasMany(Attendance::class, ['lesson_id' => 'id']);
    }

    public function getHomeworks(): ActiveQuery
    {
        return $this->hasMany(Homework::class, ['lesson_id' => 'id']);
    }

    /**
     * Eligible students query based on memberships active at the time of this lesson.
     */
    public function getEligibleStudentsQuery(): ActiveQuery
    {
        $groupId = $this->getGroupId();
        return Users::find()
            ->innerJoin('student_group_memberships sgm', 'sgm.student_id = users.id')
            ->where(['sgm.group_id' => $groupId])
            ->andWhere(['<=', 'sgm.joined_at', $this->starts_at])
            ->andWhere([
                'or',
                ['sgm.left_at' => null],
                ['>=', 'sgm.left_at', $this->starts_at],
            ]);
    }
}
