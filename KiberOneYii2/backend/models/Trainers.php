<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "trainers".
 *
 * @property int $id
 * @property string $name
 * @property string $value
 * @property string|null $url
 * @property int $is_active
 * @property string $created_at
 * @property string $updated_at
 */
class Trainers extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName(): string
    {
        return 'trainers';
    }

    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['name', 'value'], 'required'],
            [['is_active'], 'integer'],
            [['created_at', 'updated_at'], 'safe'],
            [['name'], 'string', 'max' => 100],
            [['value'], 'string', 'max' => 55],
            [['url'], 'string', 'max' => 255],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels(): array
    {
        return [
            'id' => 'ID',
            'name' => 'Название',
            'value' => 'Значение',
            'url' => 'Ссылка',
            'is_active' => 'Активен',
            'created_at' => 'Создано',
            'updated_at' => 'Обновлено',
        ];
    }
}
