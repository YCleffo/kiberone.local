<?php

namespace backend\components\validators;

use yii\validators\Validator;

class PasswordStrengthValidator extends Validator
{
    public int $min = 8;

    /**
     * @param \yii\base\Model $model
     * @param string $attribute
     * @return void
     */
    public function validateAttribute($model, $attribute)
    {
        $result = $this->validateValue($model->$attribute);
        if ($result !== null) {
            $model->addError($attribute, $result[0]);
        }
    }

    /**
     * @param mixed $value
     * @return array|null
     */
    protected function validateValue($value)
    {
        if (mb_strlen((string)$value) < $this->min) {
            return ['Пароль должен быть не менее ' . $this->min . ' символов.', []];
        }

        if (!preg_match('/[A-Za-zА-Яа-я]/', (string)$value) || !preg_match('/\d/', (string)$value)) {
            return ['Пароль должен содержать как минимум одну букву и одну цифру.', []];
        }

        return null;
    }
}
