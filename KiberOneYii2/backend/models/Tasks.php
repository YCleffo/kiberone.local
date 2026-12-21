<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "tasks".
 *
 * @property int $id
 * @property string $date
 * @property string $time
 * @property string $title
 * @property string|null $description
 * @property string $direction
 * @property int $admin_id
 * @property string|null $deadline Computed date/time alias used by API queries.
 * @property Admins|null $admin
 *
 */
class Tasks extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName(): string
    {
        return 'tasks';
    }

    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            // [['date', 'time', 'title', 'direction'], 'required'],
            [['date', 'time', 'deadline'], 'safe'],
            [['description', 'direction'], 'string'],
            [['title'], 'string', 'max' => 255],
            [['admin_id'], 'integer'],
            [['admin_id'], 'exist', 'skipOnError' => true, 'targetClass' => Admins::class, 'targetAttribute' => ['admin_id' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'date' => 'Дата',
            'time' => 'Время',
            'title' => 'Название',
            'description' => 'Описание',
            'direction' => 'Тип',
            'admin_id' => 'Администратор',
        ];
    }

    /**
     * Computed date/time alias used by API queries and audit metadata.
     *
     * @return string|null
     */
    public function getDeadline(): ?string
    {
        if (empty($this->date) && empty($this->time)) {
            return null;
        }
        return trim(($this->date ?? '') . ' ' . ($this->time ?? '')) ?: null;
    }

    /**
     * @param string|null $value
     */
    public function setDeadline(?string $value): void
    {
        if ($value === null || trim($value) === '') {
            return;
        }
        $value = trim($value);
        if (strpos($value, 'T') !== false) {
            [$date, $time] = explode('T', $value, 2);
            $this->date = $date;
            $this->time = substr($time, 0, 8);
        } elseif (strpos($value, ' ') !== false) {
            [$date, $time] = explode(' ', $value, 2);
            $this->date = $date;
            $this->time = $time;
        } else {
            $this->date = $value;
        }
    }

    public function getAdmin(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Admins::class, ['id' => 'admin_id']);
    }
}
