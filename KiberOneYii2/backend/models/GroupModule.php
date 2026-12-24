<?php

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\Expression;
use yii\db\Query;

/**
 * This is the model class for table "group_modules".
 *
 * @property int $id
 * @property int $group_id
 * @property int $module_id
 * @property int $position
 * @property string $status
 * @property string|null $last_progress_day
 * @property string|null $started_at
 * @property string|null $finished_at
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Groups $group
 * @property Module $module
 * @property Lesson[] $lessons
 * @property-read int $completedLessonsCount
 * @property-read int $totalLessonsCount
 */
class GroupModule extends ActiveRecord
{
    public const STATUS_PLANNED = 'planned';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public static function tableName(): string
    {
        return 'group_modules';
    }

    public function rules(): array
    {
        return [
            [['group_id', 'module_id'], 'required'],
            [['group_id', 'module_id', 'position'], 'integer'],
            [['position'], 'default', 'value' => null],
            [['status'], 'string'],
            [['status'], 'in', 'range' => [self::STATUS_PLANNED, self::STATUS_ACTIVE, self::STATUS_COMPLETED, self::STATUS_CANCELLED]],
            [['status'], 'default', 'value' => self::STATUS_PLANNED],
            [['started_at', 'finished_at', 'created_at', 'updated_at'], 'safe'],
            [['group_id'], 'exist', 'skipOnError' => true, 'targetClass' => Groups::class, 'targetAttribute' => ['group_id' => 'id']],
            [['module_id'], 'exist', 'skipOnError' => true, 'targetClass' => Module::class, 'targetAttribute' => ['module_id' => 'id']],
            [['group_id', 'position'], 'unique', 'targetAttribute' => ['group_id', 'position']],
            ['status', 'validateSingleActiveModule'],
        ];
    }

    public function validateSingleActiveModule(string $attribute, ?array $params = null): void
    {
        if ($this->status !== self::STATUS_ACTIVE || empty($this->group_id)) {
            return;
        }

        $query = static::find()
            ->where(['group_id' => $this->group_id, 'status' => self::STATUS_ACTIVE]);

        if (!$this->isNewRecord) {
            $query->andWhere(['!=', 'id', $this->id]);
        }

        if ($query->exists()) {
            $this->addError($attribute, "Группа {$this->group_id} уже имеет активный учебный модуль.");
        }
    }

    /**
     * @param bool $insert
     */
    public function beforeSave($insert): bool
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }

        if ($insert && (empty($this->position) || $this->position <= 0)) {
            $max = (int)static::find()->where(['group_id' => $this->group_id])->max('position');
            $this->position = $max + 1;
        }

        if ($this->status === self::STATUS_PLANNED) {
            $this->started_at = null;
            $this->finished_at = null;
        } elseif ($this->status === self::STATUS_ACTIVE) {
            if (empty($this->started_at)) {
                $this->started_at = date('Y-m-d H:i:s');
            }
            $this->finished_at = null;
        } elseif ($this->status === self::STATUS_COMPLETED) {
            if (empty($this->started_at)) {
                $this->started_at = date('Y-m-d H:i:s');
            }
            if (empty($this->finished_at)) {
                $this->finished_at = date('Y-m-d H:i:s');
            }
        } elseif ($this->status === self::STATUS_CANCELLED) {
            if (empty($this->finished_at)) {
                $this->finished_at = date('Y-m-d H:i:s');
            }
        }

        return true;
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'group_id' => 'Группа',
            'module_id' => 'Модуль',
            'position' => 'Позиция',
            'status' => 'Статус',
            'started_at' => 'Дата начала',
            'finished_at' => 'Дата окончания',
            'created_at' => 'Создано',
            'updated_at' => 'Обновлено',
        ];
    }

    public function getGroup(): ActiveQuery
    {
        return $this->hasOne(Groups::class, ['id' => 'group_id']);
    }

    public function getModule(): ActiveQuery
    {
        return $this->hasOne(Module::class, ['id' => 'module_id']);
    }

    public function getLessons(): ActiveQuery
    {
        return $this->hasMany(Lesson::class, ['group_module_id' => 'id'])->orderBy(['lesson_number' => SORT_ASC]);
    }

    public function getCompletedLessonsCount(): int
    {
        return (int)Lesson::find()
            ->alias('l')
            ->where(['l.group_module_id' => $this->id])
            ->andWhere([
                'or',
                ['l.status' => Lesson::STATUS_COMPLETED],
                [
                    'exists',
                    (new Query())
                        ->select(new Expression('1'))
                        ->from(Attendance::tableName() . ' a')
                        ->where('a.lesson_id = l.id'),
                ],
            ])
            ->count();
    }

    public function getTotalLessonsCount(): int
    {
        return $this->module ? (int)$this->module->lessons_count : 8;
    }

    public function syncStatusFromProgress(): bool
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return false;
        }
        $totalLessons = $this->getTotalLessonsCount();
        if ($totalLessons < 1) {
            return false;
        }
        if ($this->getCompletedLessonsCount() < $totalLessons) {
            return false;
        }

        $this->status = self::STATUS_COMPLETED;
        if (empty($this->finished_at)) {
            $this->finished_at = date('Y-m-d H:i:s');
        }

        return (bool)$this->save(false);
    }
}
