<?php

namespace backend\forms\auth;

use yii\base\Model;

final class EmailChangeRequestForm extends Model
{
    /**
     * @var int|null
     */
    public $id;

    /**
     * @var string|null
     */
    public $newEmail;

    public function rules(): array
    {
        return [
            [['newEmail'], 'required'],
            [['newEmail'], 'trim'],
            [['newEmail'], 'email'],
            [['newEmail'], 'string', 'max' => 255],
            [['id'], 'integer'],
        ];
    }
}
