<?php

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * This is the model class for table "attendance".
 *
 * @property int $id
 * @property int $lesson_id
 * @property int $student_id
 * @property string $status
 * @property int $additional_cyberon
 * @property int $penalty
 * @property int $penalty_count
 * @property int $cyberon
 * @property int $restorative
 * @property string|null $comment
 * @property int|null $created_by_staff_id
 * @property int|null $updated_by_staff_id
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Lesson $lesson
 * @property Users $student
 * @property Admins|null $createdByStaff
 * @property Admins|null $updatedByStaff
 * @property TypingRecords[] $typingRecords
 * @property Groups|null $group
 */
class Attendance extends ActiveRecord
{
    public const STATUS_PRESENT = 'present';
    public const STATUS_ABSENT = 'absent';
    public const STATUS_LATE = 'late';
    public const STATUS_EXCUSED = 'excused';

    public static function tableName(): string
    {
        return 'attendance';
    }

    public function rules(): array
    {
        return [
            [['lesson_id', 'student_id'], 'required'],
            [['lesson_id', 'student_id', 'additional_cyberon', 'penalty', 'penalty_count', 'cyberon', 'restorative', 'created_by_staff_id', 'updated_by_staff_id'], 'integer'],
            [['additional_cyberon', 'penalty', 'penalty_count', 'cyberon', 'restorative'], 'default', 'value' => 0],
            [['status'], 'string'],
            [['status'], 'in', 'range' => [self::STATUS_PRESENT, self::STATUS_ABSENT, self::STATUS_LATE, self::STATUS_EXCUSED]],
            [['status'], 'default', 'value' => self::STATUS_PRESENT],
            [['comment'], 'string'],
            [['created_at', 'updated_at'], 'safe'],
            [['lesson_id', 'student_id'], 'unique', 'targetAttribute' => ['lesson_id', 'student_id']],
            [['lesson_id'], 'exist', 'skipOnError' => true, 'targetClass' => Lesson::class, 'targetAttribute' => ['lesson_id' => 'id']],
            [['student_id'], 'exist', 'skipOnError' => true, 'targetClass' => Users::class, 'targetAttribute' => ['student_id' => 'id']],
            [['created_by_staff_id'], 'exist', 'skipOnError' => true, 'targetClass' => Admins::class, 'targetAttribute' => ['created_by_staff_id' => 'id']],
            [['updated_by_staff_id'], 'exist', 'skipOnError' => true, 'targetClass' => Admins::class, 'targetAttribute' => ['updated_by_staff_id' => 'id']],
            ['student_id', 'validateStudentMembership'],
        ];
    }

    public function validateStudentMembership(string $attribute, ?array $params = null): void
    {
        if (empty($this->student_id) || empty($this->lesson_id)) {
            return;
        }

        $lesson = $this->lesson ?: Lesson::findOne($this->lesson_id);
        if (!$lesson || !$lesson->groupModule) {
            return;
        }

        $groupId = (int)$lesson->groupModule->group_id;
        $startsAt = $lesson->starts_at;

        $hasMembership = StudentGroupMembership::find()
            ->where(['student_id' => $this->student_id, 'group_id' => $groupId])
            ->andWhere(['<=', 'joined_at', $startsAt])
            ->andWhere([
                'or',
                ['left_at' => null],
                ['>=', 'left_at', $startsAt],
            ])
            ->exists();

        if (!$hasMembership) {
            $this->addError($attribute, "Ученик ID {$this->student_id} не состоял в группе ID {$groupId} на момент занятия ({$startsAt}).");
        }
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ID',
            'lesson_id' => 'Занятие',
            'student_id' => 'Ученик',
            'status' => 'Статус',
            'additional_cyberon' => 'Дополнительные кибероны',
            'penalty' => 'Штраф',
            'penalty_count' => 'Количество штрафов',
            'cyberon' => 'Кибероны',
            'restorative' => 'Восстановительное занятие',
            'comment' => 'Комментарий',
            'created_by_staff_id' => 'Создал',
            'updated_by_staff_id' => 'Обновил',
            'created_at' => 'Создано',
            'updated_at' => 'Обновлено',
        ];
    }

    public function getLesson(): ActiveQuery
    {
        return $this->hasOne(Lesson::class, ['id' => 'lesson_id']);
    }

    public function getStudent(): ActiveQuery
    {
        return $this->hasOne(Users::class, ['id' => 'student_id']);
    }

    public function getGroup(): ActiveQuery
    {
        return $this->hasOne(Groups::class, ['id' => 'group_id'])->via('lesson');
    }

    public function getCreatedByStaff(): ActiveQuery
    {
        return $this->hasOne(Admins::class, ['id' => 'created_by_staff_id']);
    }

    public function getUpdatedByStaff(): ActiveQuery
    {
        return $this->hasOne(Admins::class, ['id' => 'updated_by_staff_id']);
    }

    public function getTypingRecords(): ActiveQuery
    {
        return $this->hasMany(TypingRecords::class, ['attendance_id' => 'id']);
    }
}
