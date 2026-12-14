<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var yii\db\ActiveRecord $model */
/** @var array|null $fields */
/** @var array|null $formOptions */
/** @var array|null $extraActions */
/** @var string|null $title */

$this->title = $title ?? 'Редактировать';
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="crud-update scroll__form__update__create">
    <h1 class="crud-page-title"><?= Html::encode($this->title) ?></h1>

    <?= $this->render('@backend/views/layouts/crud/_form', [
        'model' => $model,
        'fields' => $fields ?? [],
        'formOptions' => $formOptions ?? [],
        'extraActions' => $extraActions ?? [],
    ]) ?>
</div>
