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

    public function rules()
    {
        return [
            [['email', 'password'], 'required'],
            ['password', 'validatePassword'],
        ];
    }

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
            }
        }
    }

    public function login()
    {
        if ($this->validate()) {
            $user = $this->getUser();
            if ($user) {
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

    // public function validatePassword($attribute, $params)
    // {
    //     if (!$this->hasErrors()) {
    //         $user = $this->getUser();
    //         if (!$user) {
    //             $this->addError('email', 'Сотрудник с таким email не найден.');
    //         } elseif ($this->password !== $user->password) {
    //             $this->addError('password', 'Неверный пароль.');
    //         }
    //     }
    // }

    // public function login()
    // {
    //     if ($this->validate()) {
    //         return Yii::$app->user->login($this->getUser(), 3600 * 24 * 30);
    //     }
    //     return false;
    // }

    // protected function getUser()
    // {
    //     if ($this->_admins === false) {
    //         $this->_admins = Admins::findOne(['email' => $this->email]);
    //     }
    //     return $this->_admins;
    // }
}
