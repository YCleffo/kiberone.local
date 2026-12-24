<?php

use backend\widgets\CrudForm;

/** @var yii\web\View $this */
/** @var yii\db\ActiveRecord $model */
/** @var array|null $fields */
/** @var array|null $formOptions */
/** @var array|null $extraActions */
?>
<?= CrudForm::widget([
    'model' => $model,
    'fields' => $fields ?? [],
    'formOptions' => $formOptions ?? [],
    'extraActions' => $extraActions ?? [],
    'cancelRoute' => $cancelRoute ?? ['index'],
]) ?>
