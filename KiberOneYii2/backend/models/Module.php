<?php

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * This is the model class for table "modules".
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int $lessons_count
 * @property string $created_at
 * @property string $updated_at
 *
 * @property GroupModule[] $groupModules
 */
class Module extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'modules';
    }

    public function rules(): array
    {
        return [
            [['name'], 'required'],
            [['name'], 'string', 'max' => 100],
            [['description'], 'string'],
            [['lessons_count'], 'integer', 'min' => 1],
            [['lessons_count'], 'default', 'value' => 8],
            [['created_at', 'updated_at'], 'safe'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'name' => 'Название модуля',
            'description' => 'Описание',
            'lessons_count' => 'Количество занятий',
            'created_at' => 'Создано',
            'updated_at' => 'Обновлено',
        ];
    }

    public function getGroupModules(): ActiveQuery
    {
        return $this->hasMany(GroupModule::class, ['module_id' => 'id']);
    }
}
