<?php

namespace backend\forms\auth;

use yii\base\Model;

final class EmailChangeConfirmForm extends Model
{
    /**
     * @var int|null
     */
    public $id;

    /**
     * @var string|null
     */
    public $newEmail;

    /**
     * @var string|null
     */
    public $confirmCode;

    public function rules(): array
    {
        return [
            [['newEmail', 'confirmCode'], 'required'],
            [['newEmail'], 'trim'],
            [['newEmail'], 'email'],
            [['newEmail'], 'string', 'max' => 255],
            [['confirmCode'], 'trim'],
            [['confirmCode'], 'match', 'pattern' => '/^\d{6}$/', 'message' => 'Код подтверждения должен состоять из 6 цифр.'],
            [['id'], 'integer'],
        ];
    }
}
