<?php

namespace backend\forms\auth;

use backend\components\auth\PrincipalResolver;
use yii\base\Model;

final class PasswordResetRequestForm extends Model
{
    /**
     * @var string|null
     */
    public $email;

    /**
     * @var string
     */
    public $account_type = 'auto';

    public function rules(): array
    {
        return [
            [['email'], 'required'],
            [['email'], 'trim'],
            [['email'], 'email'],
            [['email'], 'string', 'max' => 255],
            [['account_type'], 'default', 'value' => 'auto'],
            [['account_type'], 'in', 'range' => [
                'auto',
                PrincipalResolver::ACTOR_STAFF,
                PrincipalResolver::ACTOR_STUDENT,
                PrincipalResolver::ACTOR_PARENT,
            ]],
        ];
    }
}
