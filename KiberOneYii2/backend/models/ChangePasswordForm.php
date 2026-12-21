<?php

namespace app\models;

use backend\components\validators\PasswordStrengthValidator;
use backend\services\auth\PasswordService;
use RuntimeException;
use yii\base\Model;

class ChangePasswordForm extends Model
{
    /**
     * @var string
     */
    public $newPassword;

    /**
     * @var \yii\db\ActiveRecord|null
     */
    private $_user;

    /**
     * @param \yii\db\ActiveRecord|null $user
     * @param array $config
     */
    public function __construct($user, $config = [])
    {
        $this->_user = $user;
        parent::__construct($config);
    }

    public function rules(): array
    {
        return [
            [['newPassword'], 'required'],
            [['newPassword'], PasswordStrengthValidator::class],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'newPassword' => 'Новый пароль',
        ];
    }

    /**
     * @return bool
     */
    public function changePassword()
    {
        if (!$this->validate()) {
            return false;
        }

        if ($this->_user === null) {
            $this->addError('newPassword', 'Аккаунт не найден.');
            return false;
        }

        try {
            $service = new PasswordService();
            $service->resetActorPassword(
                $service->actorTypeFor($this->_user),
                $this->_user,
                (string)$this->newPassword,
                false
            );
            return true;
        } catch (RuntimeException $exception) {
            $this->addError('newPassword', $exception->getMessage());
        }

        return false;
    }
}
