<?php

namespace app\models;

use RuntimeException;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\Connection;

/**
 * This is the model class for table "student_group_memberships".
 *
 * @property int $id
 * @property int $student_id
 * @property int $group_id
 * @property string $joined_at
 * @property string|null $left_at
 * @property string $status
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Users $student
 * @property Groups $group
 */
class StudentGroupMembership extends ActiveRecord
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_TRANSFERRED = 'transferred';

    public static function tableName(): string
    {
        return 'student_group_memberships';
    }

    public function rules(): array
    {
        return [
            [['student_id', 'group_id', 'joined_at'], 'required'],
            [['student_id', 'group_id'], 'integer'],
            [['joined_at', 'left_at', 'created_at', 'updated_at'], 'safe'],
            [['status'], 'string'],
            [['status'], 'in', 'range' => [self::STATUS_ACTIVE, self::STATUS_COMPLETED, self::STATUS_TRANSFERRED]],
            [['status'], 'default', 'value' => self::STATUS_ACTIVE],
            [['student_id'], 'exist', 'skipOnError' => true, 'targetClass' => Users::class, 'targetAttribute' => ['student_id' => 'id']],
            [['group_id'], 'exist', 'skipOnError' => true, 'targetClass' => Groups::class, 'targetAttribute' => ['group_id' => 'id']],
            ['status', 'validateSingleActiveMembership'],
        ];
    }

    public function validateSingleActiveMembership(string $attribute, ?array $params = null): void
    {
        if ($this->status !== self::STATUS_ACTIVE || empty($this->student_id)) {
            return;
        }

        $query = static::find()
            ->where(['student_id' => $this->student_id, 'status' => self::STATUS_ACTIVE]);

        if (!$this->isNewRecord) {
            $query->andWhere(['!=', 'id', $this->id]);
        }

        if ($query->exists()) {
            $this->addError($attribute, "Ученик {$this->student_id} уже имеет активное членство в группе.");
        }
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'student_id' => 'Ученик',
            'group_id' => 'Группа',
            'joined_at' => 'Дата вступления',
            'left_at' => 'Дата выхода',
            'status' => 'Статус',
            'created_at' => 'Создано',
            'updated_at' => 'Обновлено',
        ];
    }

    public function getStudent(): ActiveQuery
    {
        return $this->hasOne(Users::class, ['id' => 'student_id']);
    }

    public function getGroup(): ActiveQuery
    {
        return $this->hasOne(Groups::class, ['id' => 'group_id']);
    }

    /**
     * Единственное место, где описано правило «ученик состоял в группе на момент времени»:
     * вступил не позже момента и ещё не вышел (или вышел не раньше).
     * Используется валидацией посещаемости и выборкой допустимых учеников занятия.
     *
     * @param string $alias Префикс таблицы-алиаса (например, 'sgm') или '' без префикса.
     * @return array Условие для ActiveQuery.
     */
    public static function memberAtCondition(string $alias, string $moment): array
    {
        $prefix = $alias === '' ? '' : $alias . '.';

        return [
            'and',
            ['<=', $prefix . 'joined_at', $moment],
            ['or', [$prefix . 'left_at' => null], ['>=', $prefix . 'left_at', $moment]],
        ];
    }

    /**
     * Состоял ли ученик в группе на указанный момент (начало занятия).
     */
    public static function wasMemberAt(int $studentId, int $groupId, string $moment): bool
    {
        return static::find()
            ->where(['student_id' => $studentId, 'group_id' => $groupId])
            ->andWhere(self::memberAtCondition('', $moment))
            ->exists();
    }

    /** @param int[] $studentIds */
    public static function replaceGroupRoster(int $groupId, array $studentIds): void
    {
        $changedAt = date('Y-m-d H:i:s');
        sort($studentIds, SORT_NUMERIC);
        foreach ($studentIds as $studentId) {
            static::transferStudent($studentId, $groupId, $changedAt);
        }

        static::updateAll([
            'status' => self::STATUS_COMPLETED,
            'left_at' => $changedAt,
            'updated_at' => $changedAt,
        ], ['and', [
            'group_id' => $groupId,
            'status' => self::STATUS_ACTIVE,
            'left_at' => null,
        ], ['not in', 'student_id', $studentIds]]);
    }

    /**
     * Atomically transfer a student to another group with row-level locking.
     *
     * @param int $studentId
     * @param int $newGroupId
     * @param string|null $transferTime
     * @return self The newly created active membership
     * @throws \Throwable
     */
    public static function transferStudent(int $studentId, int $newGroupId, ?string $transferTime = null): self
    {
        return static::getDb()->transaction(static function (Connection $db) use ($studentId, $newGroupId, $transferTime): self {
            $time = $transferTime ?: date('Y-m-d H:i:s');
            $activeQuery = static::find()->where(['student_id' => $studentId, 'status' => self::STATUS_ACTIVE]);
            if ($db->driverName === 'mysql') {
                // Lock the student even when there is no active membership yet.
                $studentExists = $db->createCommand('SELECT [[id]] FROM {{%users}} WHERE [[id]] = :id FOR UPDATE', [
                    ':id' => $studentId,
                ])->queryScalar();
                if ($studentExists === false) {
                    throw new RuntimeException('Ученик не найден.');
                }
                $command = $activeQuery->createCommand($db);
                $activeQuery = static::findBySql($command->getSql() . ' FOR UPDATE', $command->params);
            }

            $activeMembership = $activeQuery->one($db);
            if ($activeMembership instanceof self) {
                if ((int)$activeMembership->group_id === $newGroupId) {
                    return $activeMembership;
                }
                $activeMembership->status = self::STATUS_TRANSFERRED;
                $activeMembership->left_at = $time;
                if (!$activeMembership->save(false, ['status', 'left_at'])) {
                    throw new RuntimeException('Не удалось завершить предыдущее членство ученика.');
                }
            }

            $newMembership = new self([
                'student_id' => $studentId,
                'group_id' => $newGroupId,
                'status' => self::STATUS_ACTIVE,
                'joined_at' => $time,
                'left_at' => null,
            ]);

            if (!$newMembership->save()) {
                throw new RuntimeException('Не удалось создать новое членство ученика: ' . json_encode($newMembership->getErrors()));
            }

            return $newMembership;
        });
    }
}
