<?php

namespace backend\forms;

use app\models\Attendance;
use app\models\Lesson;
use app\models\Users;
use yii\base\Model;

final class AttendanceRecordForm extends Model
{
    /**
     * Потолок числовых полей посещаемости: отрицательные значения запрещаны,
     * произвольные переполнения — тоже. Реальные начисления на порядок меньше.
     */
    public const MAX_VALUE = 100000;

    /** @var int|null */
    public $lesson_id;

    /** @var int|null */
    public $student_id;

    /** @var string|null */
    public $status;

    /** @var int|null */
    public $additional_cyberon;

    /** @var int|null */
    public $penalty;

    /** @var int|null */
    public $penalty_count;

    /** @var int|null */
    public $cyberon;

    /** @var int|null */
    public $restorative;

    /** @var string|null */
    public $comment;

    public function rules(): array
    {
        return [
            [['student_id', 'status'], 'required'],
            [['lesson_id', 'student_id'], 'integer'],
            [
                ['additional_cyberon', 'penalty', 'penalty_count', 'cyberon', 'restorative'],
                'number',
                'integerOnly' => true,
                'min' => 0,
                'max' => self::MAX_VALUE,
                'message' => 'Значение должно быть целым числом.',
                'tooSmall' => 'Значение не может быть отрицательным.',
                'tooBig' => 'Значение не может превышать {max}.',
            ],
            [['additional_cyberon', 'penalty', 'penalty_count', 'cyberon', 'restorative'], 'default', 'value' => 0],
            [['status'], 'string'],
            [['status'], 'in', 'range' => [
                Attendance::STATUS_PRESENT,
                Attendance::STATUS_ABSENT,
                Attendance::STATUS_LATE,
                Attendance::STATUS_EXCUSED,
            ]],
            [['comment'], 'string'],
            [['student_id'], 'exist', 'skipOnError' => true, 'targetClass' => Users::class, 'targetAttribute' => ['student_id' => 'id']],
            [['lesson_id'], 'exist', 'skipOnError' => true, 'targetClass' => Lesson::class, 'targetAttribute' => ['lesson_id' => 'id']],
        ];
    }
}
