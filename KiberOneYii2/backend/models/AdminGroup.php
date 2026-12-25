<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "admin_group".
 *
 * @property int $admin_id
 * @property int $group_id
 *
 * @property Admins $admin
 * @property Groups $group
 * @property-read array $errors
 */
class AdminGroup extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName(): string
    {
        return 'admin_group';
    }

    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['admin_id', 'group_id'], 'required'],
            [['admin_id', 'group_id'], 'integer'],
            [['admin_id', 'group_id'], 'unique', 'targetAttribute' => ['admin_id', 'group_id']],
            [['admin_id'], 'exist', 'skipOnError' => true, 'targetClass' => Admins::class, 'targetAttribute' => ['admin_id' => 'id']],
            [['group_id'], 'exist', 'skipOnError' => true, 'targetClass' => Groups::class, 'targetAttribute' => ['group_id' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels(): array
    {
        return [
            'admin_id' => 'Администратор',
            'group_id' => 'Группа',
        ];
    }

    /**
     * Идентификаторы групп, закреплённых за сотрудником (уникальные, intval).
     * Единый источник для скоупинга групп в сервисах staff — без inline-дублей запроса.
     *
     * @return int[]
     */
    public static function groupIdsForAdmin(int $adminId): array
    {
        $ids = static::find()->select('group_id')->where(['admin_id' => $adminId])->column();

        return array_values(array_unique(array_map('intval', $ids)));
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
}
