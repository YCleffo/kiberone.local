<?php

namespace backend\forms;

use app\models\Users;
use yii\base\Model;

final class TrainerUserRecordForm extends Model
{
    /**
     * @var string|null
     */
    public $trainerId;

    /**
     * @var int|null
     */
    public $userId;

    public function rules(): array
    {
        return [
            [['trainerId', 'userId'], 'required'],
            [['userId'], 'integer'],
            [['trainerId'], 'string'],
            [['userId'], 'exist', 'targetClass' => Users::class, 'targetAttribute' => 'id'],
        ];
    }
}
