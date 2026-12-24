<?php

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $student_id
 * @property string $practice_date
 * @property float|string $wpm
 * @property float|string $raw_wpm
 * @property float|string $accuracy
 * @property float|string $consistency
 * @property int $errors
 * @property int $corrections
 * @property int $elapsed_ms
 * @property string $mode
 * @property string $language
 * @property int $words
 * @property int $chars
 * @property string|null $wpm_samples
 * @property string $created_at
 * @property string|null $attempt_id
 * @property string|null $attempt_hash
 *
 * @property Users $student
 */
class StudentTypingResult extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'student_typing_results';
    }

    public function rules(): array
    {
        return [
            [['student_id', 'practice_date', 'created_at'], 'required'],
            [['wpm', 'raw_wpm', 'accuracy', 'consistency'], 'number'],
            [['student_id', 'errors', 'corrections', 'elapsed_ms', 'words', 'chars'], 'integer'],
            [['wpm_samples'], 'safe'],
            [['mode'], 'string', 'max' => 32],
            [['language'], 'string', 'max' => 8],
            [['attempt_id', 'attempt_hash'], 'string', 'max' => 64],
            [['student_id'], 'exist', 'targetClass' => Users::class, 'targetAttribute' => ['student_id' => 'id']],
        ];
    }

    public function getStudent(): ActiveQuery
    {
        return $this->hasOne(Users::class, ['id' => 'student_id']);
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'student_id' => 'Ученик',
            'practice_date' => 'Дата практики',
            'wpm' => 'Скорость, слов/мин',
            'raw_wpm' => 'Исходная скорость, слов/мин',
            'accuracy' => 'Точность, %',
            'consistency' => 'Стабильность',
            'errors' => 'Ошибки',
            'corrections' => 'Исправления',
            'elapsed_ms' => 'Время, мс',
            'mode' => 'Режим',
            'language' => 'Язык',
            'words' => 'Слов',
            'chars' => 'Символов',
            'wpm_samples' => 'Замеры скорости',
            'created_at' => 'Создано',
            'attempt_id' => 'ИД попытки',
            'attempt_hash' => 'Хэш попытки',
        ];
    }
}
