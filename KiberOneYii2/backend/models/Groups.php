<?php

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\Connection;
use yii\db\Query;
use yii\web\ConflictHttpException;

/**
 * This is the model class for table "groups".
 *
 * @property int $id
 * @property string $name
 * @property string $day
 * @property string $time
 *
 * @property StudentGroupMembership[] $memberships
 * @property StudentGroupMembership[] $activeMemberships
 * @property Users[] $students
 * @property Users[] $allStudents
 * @property GroupModule[] $groupModules
 * @property GroupModule|null $activeGroupModule
 * @property Lesson[] $lessons
 * @property Admins[] $admins
 */
class Groups extends ActiveRecord
{
    /** @var list<int|string>|int|string Selected student IDs from the admin form. */
    public $users = [];

    public static function tableName(): string
    {
        return 'groups';
    }

    public function rules(): array
    {
        return [
            [['name', 'day', 'time'], 'required'],
            [['name', 'day', 'time'], 'string', 'max' => 100],
            [['users'], 'safe'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'name' => 'Название группы',
            'day' => 'День',
            'time' => 'Время',
            'teacher' => 'Преподаватель',
            'users' => 'Ученики',
        ];
    }

    /**
     * @return bool
     */
    public function beforeValidate()
    {
        if (parent::beforeValidate()) {
            $this->name = $this->day . ' ' . $this->time;
            return true;
        }
        return false;
    }

    public function lockForWrite(): bool
    {
        $db = static::getDb();
        if ($db->driverName !== 'mysql') {
            return static::find()->where(['id' => $this->id])->exists();
        }

        return $db->createCommand('SELECT [[id]] FROM {{%groups}} WHERE [[id]] = :id FOR UPDATE', [
            ':id' => $this->id,
        ])->queryScalar() !== false;
    }

    /**
     * @return int|false
     */
    public function delete()
    {
        if ($this->getIsNewRecord()) {
            return parent::delete();
        }

        return static::getDb()->transaction(function (Connection $db): int|false {
            if (!$this->lockForWrite()) {
                return 0;
            }

            foreach ([StudentGroupMembership::tableName(), GroupModule::tableName()] as $table) {
                $query = (new Query())->select('id')->from($table)->where(['group_id' => $this->id])->limit(1);
                $command = $query->createCommand($db);
                if ($db->driverName === 'mysql') {
                    $command = $db->createCommand($command->getSql() . ' FOR UPDATE', $command->params);
                }
                if ($command->queryScalar() !== false) {
                    throw new ConflictHttpException('Группу с учебной историей или учениками удалить нельзя.');
                }
            }

            return parent::delete();
        });
    }

    public function getMemberships(): ActiveQuery
    {
        return $this->hasMany(StudentGroupMembership::class, ['group_id' => 'id']);
    }

    public function getActiveMemberships(): ActiveQuery
    {
        return $this->hasMany(StudentGroupMembership::class, ['group_id' => 'id'])
            ->andOnCondition(['student_group_memberships.status' => StudentGroupMembership::STATUS_ACTIVE, 'student_group_memberships.left_at' => null]);
    }

    public function getUsers(): ActiveQuery
    {
        return $this->hasMany(Users::class, ['id' => 'student_id'])
            ->via('activeMemberships');
    }

    public function getStudents(): ActiveQuery
    {
        return $this->getUsers();
    }

    public function getAllStudents(): ActiveQuery
    {
        return $this->hasMany(Users::class, ['id' => 'student_id'])
            ->via('memberships');
    }

    public function getUsersList(): array
    {
        return $this->getUsers()->all();
    }

    public function getGroupModules(): ActiveQuery
    {
        return $this->hasMany(GroupModule::class, ['group_id' => 'id'])
            ->orderBy(['position' => SORT_ASC]);
    }

    public function getActiveGroupModule(): ActiveQuery
    {
        return $this->hasOne(GroupModule::class, ['group_id' => 'id'])
            ->andOnCondition(['group_modules.status' => GroupModule::STATUS_ACTIVE]);
    }

    public function getLessons(): ActiveQuery
    {
        return $this->hasMany(Lesson::class, ['group_module_id' => 'id'])->via('groupModules')
            ->orderBy(['starts_at' => SORT_ASC]);
    }

    /**
     * Преподаватели, за которыми закреплена группа (связь admin_group).
     */
    public function getAdmins(): ActiveQuery
    {
        return $this->hasMany(Admins::class, ['id' => 'admin_id'])
            ->viaTable('admin_group', ['group_id' => 'id']);
    }

    /**
     * Имена преподавателей группы одной строкой для списков и выгрузки.
     */
    public function getTeacher(): string
    {
        $names = array_map(
            static fn (Admins $admin): string => $admin->fullName,
            $this->admins ?? []
        );

        return $names === [] ? '—' : implode(', ', $names);
    }
}
