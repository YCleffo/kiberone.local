<?php

namespace app\models;

use backend\services\audit\SecurityEventService;
use Yii;
use yii\base\Model;

class LoginForm extends Model
{
    /**
     * @var string
     */
    public $email;

    /**
     * @var string
     */
    public $password;

    /**
     * @var Admins|false|null
     */
    private $_user = false;

    public function rules(): array
    {
        return [
            [['email'], 'trim'],
            [['email'], 'required', 'message' => 'Введите электронную почту.'],
            [['password'], 'required', 'message' => 'Введите пароль.'],
            ['password', 'validatePassword'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'email' => 'Электронная почта',
            'password' => 'Пароль',
        ];
    }

    /**
     * @return void
     */
    public function validatePassword()
    {
        if (!$this->hasErrors()) {
            $user = $this->getUser();
            if (!$user) {
                $this->addError('email', 'Сотрудник с таким email не найден.');
                (new SecurityEventService())->record('auth.login.failed', 'failure', ['reason' => 'staff_not_found'], $this->email);
                Yii::warning(['event' => 'staff_login_failed', 'reason' => 'not_found'], __METHOD__);
            } elseif (!Yii::$app->security->validatePassword($this->password, $user->password)) {
                (new SecurityEventService())->record('auth.login.failed', 'failure', ['reason' => 'staff_bad_password'], $this->email);
                Yii::warning(['event' => 'staff_login_failed', 'reason' => 'bad_password'], __METHOD__);
                $this->addError('password', 'Неверный пароль.');
            } elseif (!$user->isAdmin()) {
                (new SecurityEventService())->record('auth.login.failed', 'failure', ['reason' => 'staff_not_admin'], $this->email);
                Yii::warning(['event' => 'staff_login_failed', 'reason' => 'not_admin'], __METHOD__);
                $this->addError('email', 'Доступ в панель управления разрешён только администраторам и суперадминам.');
            }
        }
    }

    /**
     * @return bool
     */
    public function login()
    {
        if ($this->validate()) {
            $user = $this->getUser();
            if ($user && $user->isAdmin()) {
                return Yii::$app->user->login($user, 1209600);
            }
        }
        return false;
    }

    /**
     * @return Admins|null
     */
    protected function getUser()
    {
        if ($this->_user === false) {
            $this->_user = Admins::findOne(['email' => $this->email]);
        }
        return $this->_user;
    }
}
