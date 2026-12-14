<?php

namespace backend\forms\auth;

use yii\base\Model;

final class PasswordResetConfirmForm extends Model
{
    /**
     * @var string|null
     */
    public $token;

    /**
     * @var string|null
     */
    public $newPassword;

    /**
     * @var string|null
     */
    public $confirmPassword;

    public function rules(): array
    {
        return [
            [['token', 'newPassword', 'confirmPassword'], 'required'],
            [['token', 'newPassword', 'confirmPassword'], 'string'],
            [['newPassword'], \backend\components\validators\PasswordStrengthValidator::class],
            [['confirmPassword'], 'compare', 'compareAttribute' => 'newPassword', 'message' => 'Новый пароль и подтверждение не совпадают.'],
        ];
    }
}
