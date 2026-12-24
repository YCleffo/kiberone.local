<?php

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * This is the model class for table "homework_submissions".
 *
 * @property int $id
 * @property int $homework_assignment_id
 * @property string $status
 * @property string $content
 * @property string|null $tutor_comment
 * @property string $submitted_at
 * @property string|null $checked_at
 * @property string $created_at
 * @property string $updated_at
 *
 * @property HomeworkAssignment $assignment
 * @property Homework $homework
 * @property Users $student
 * @property HomeworkSubmissionAttachment[] $mediaAttachments
 * @property-read int|null $studentId
 * @property-read int|null $homeworkId
 */
class HomeworkSubmission extends ActiveRecord
{
    public const STATUS_NOT_SUBMITTED = 'not_submitted';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REVISION_REQUIRED = 'revision_required';
    /** Производный статус дедлайна (не хранится в БД): срок истёк, работа не принята. */
    public const STATUS_OVERDUE = 'overdue';

    public static function tableName(): string
    {
        return 'homework_submissions';
    }

    public function rules(): array
    {
        return [
            [['homework_assignment_id', 'content'], 'required'],
            [['homework_assignment_id'], 'integer'],
            [['homework_assignment_id'], 'unique'],
            [['status'], 'string'],
            [['status'], 'in', 'range' => [
                self::STATUS_NOT_SUBMITTED,
                self::STATUS_SUBMITTED,
                self::STATUS_IN_REVIEW,
                self::STATUS_ACCEPTED,
                self::STATUS_REVISION_REQUIRED,
            ]],
            [['status'], 'default', 'value' => self::STATUS_SUBMITTED],
            [['content', 'tutor_comment'], 'string'],
            [['submitted_at', 'checked_at', 'created_at', 'updated_at'], 'safe'],
            [['homework_assignment_id'], 'exist', 'skipOnError' => true, 'targetClass' => HomeworkAssignment::class, 'targetAttribute' => ['homework_assignment_id' => 'id']],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'homework_assignment_id' => 'Назначение ДЗ',
            'status' => 'Статус',
            'content' => 'Решение ученика',
            'tutor_comment' => 'Комментарий тьютора',
            'submitted_at' => 'Дата отправки',
            'checked_at' => 'Дата проверки',
            'created_at' => 'Создано',
            'updated_at' => 'Обновлено',
        ];
    }

    public function getAssignment(): ActiveQuery
    {
        return $this->hasOne(HomeworkAssignment::class, ['id' => 'homework_assignment_id']);
    }

    public function getHomework(): ActiveQuery
    {
        return $this->hasOne(Homework::class, ['id' => 'homework_id'])->via('assignment');
    }

    public function getStudent(): ActiveQuery
    {
        return $this->hasOne(Users::class, ['id' => 'student_id'])->via('assignment');
    }

    public function getStudentId(): ?int
    {
        return $this->assignment ? (int)$this->assignment->student_id : null;
    }

    public function getHomeworkId(): ?int
    {
        return $this->assignment ? (int)$this->assignment->homework_id : null;
    }

    public function getMediaAttachments(): ActiveQuery
    {
        return $this->hasMany(HomeworkSubmissionAttachment::class, ['submission_id' => 'id'])
            ->orderBy(['sort_order' => SORT_ASC, 'media_asset_id' => SORT_ASC]);
    }
}
