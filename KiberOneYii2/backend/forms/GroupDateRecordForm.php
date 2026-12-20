<?php

namespace backend\forms;

use app\models\Groups;
use yii\base\Model;

final class GroupDateRecordForm extends Model
{
    /**
     * @var int|null
     */
    public $group_id;

    /**
     * @var string|null
     */
    public $date;

    public function rules(): array
    {
        return [
            [['group_id', 'date'], 'required'],
            [['group_id'], 'integer'],
            [['date'], 'date', 'format' => 'php:Y-m-d', 'strictDateFormat' => true],
            [['group_id'], 'exist', 'targetClass' => Groups::class, 'targetAttribute' => 'id'],
        ];
    }
}
