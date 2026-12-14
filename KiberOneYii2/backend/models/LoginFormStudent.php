<?php

namespace app\models;

use backend\services\audit\SecurityEventService;
use Yii;
use yii\base\Model;

class LoginFormStudent extends Model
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
     * @var bool
     */
    public $rememberMe = false;


    /**
     * @var Users|false|null
     */
    private $_student = false;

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
            $student = $this->getstudent();
            if (!$student) {
                $this->addError('email', 'Ученик с таким email не найден.');
                (new SecurityEventService())->record('auth.login.failed', 'failure', ['reason' => 'student_not_found'], $this->email);
                Yii::warning(['event' => 'student_login_failed', 'reason' => 'not_found'], __METHOD__);
            } elseif (!Yii::$app->security->validatePassword($this->password, $student->password)) {
                (new SecurityEventService())->record('auth.login.failed', 'failure', ['reason' => 'student_bad_password'], $this->email);
                Yii::warning(['event' => 'student_login_failed', 'reason' => 'bad_password'], __METHOD__);
                $this->addError('password', 'Неверный пароль.');
            }
        }
    }

    public function login()
    {
        if ($this->validate()) {
            $student = $this->getstudent();
            if ($student) {
                return Yii::$app->student->login($student, 1209600);
            }
        }
        return false;
    }

    /**
     * @return Users|null
     */
    protected function getstudent()
    {
        if ($this->_student === false) {
            $this->_student = Users::findOne(['email' => $this->email]);
        }
        return $this->_student;
    }
}
