<?php

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * This is the model class for table "homeworks".
 *
 * @property int $id
 * @property int $lesson_id
 * @property int $author_id
 * @property string $title
 * @property string|null $description
 * @property string|null $deadline_at
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Lesson $lesson
 * @property GroupModule|null $groupModule
 * @property Groups|null $group
 * @property Admins $author
 * @property-read int|null $groupId
 * @property HomeworkAssignment[] $assignments
 * @property HomeworkSubmission[] $submissions
 * @property HomeworkMediaAttachment[] $mediaAttachments
 */
class Homework extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'homeworks';
    }

    public function rules(): array
    {
        return [
            [['lesson_id', 'author_id', 'title'], 'required'],
            [['lesson_id', 'author_id'], 'integer'],
            [['description'], 'string'],
            [['deadline_at', 'created_at', 'updated_at'], 'safe'],
            [['title'], 'string', 'max' => 255],
            [['lesson_id'], 'exist', 'skipOnError' => true, 'targetClass' => Lesson::class, 'targetAttribute' => ['lesson_id' => 'id']],
            [['author_id'], 'exist', 'skipOnError' => true, 'targetClass' => Admins::class, 'targetAttribute' => ['author_id' => 'id']],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'lesson_id' => 'Занятие',
            'author_id' => 'Автор (тьютор)',
            'title' => 'Название ДЗ',
            'description' => 'Описание задания',
            'deadline_at' => 'Крайний срок сдачи',
            'created_at' => 'Создано',
            'updated_at' => 'Обновлено',
        ];
    }

    public function getLesson(): ActiveQuery
    {
        return $this->hasOne(Lesson::class, ['id' => 'lesson_id']);
    }

    public function getGroupModule(): ActiveQuery
    {
        return $this->hasOne(GroupModule::class, ['id' => 'group_module_id'])->via('lesson');
    }

    public function getGroup(): ActiveQuery
    {
        return $this->hasOne(Groups::class, ['id' => 'group_id'])->via('groupModule');
    }

    public function getGroupId(): ?int
    {
        if ($this->lesson !== null && $this->lesson->groupId !== null) {
            return (int)$this->lesson->groupId;
        }
        if ($this->groupModule !== null) {
            return (int)$this->groupModule->group_id;
        }
        return null;
    }

    public function getAuthor(): ActiveQuery
    {
        return $this->hasOne(Admins::class, ['id' => 'author_id']);
    }

    public function getAssignments(): ActiveQuery
    {
        return $this->hasMany(HomeworkAssignment::class, ['homework_id' => 'id']);
    }

    public function getSubmissions(): ActiveQuery
    {
        return $this->hasMany(HomeworkSubmission::class, ['homework_assignment_id' => 'id'])->via('assignments');
    }

    public function getMediaAttachments(): ActiveQuery
    {
        return $this->hasMany(HomeworkMediaAttachment::class, ['homework_id' => 'id'])
            ->orderBy(['sort_order' => SORT_ASC, 'media_asset_id' => SORT_ASC]);
    }
}
