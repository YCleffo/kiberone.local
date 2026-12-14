<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\ParentInvites $model */
/** @var string $plainCode */

$this->title = 'Приглашение создано';
$this->params['breadcrumbs'][] = ['label' => 'Приглашения родителей', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="parent-invites-show-code">

    <h1><?= Html::encode($this->title) ?></h1>

    <div class="alert alert-success">
        <p><strong>Важно:</strong> Скопируйте этот код приглашения. Он будет показан <strong>только один раз</strong> и не будет сохранен в базе данных в открытом виде!</p>
        <div class="invite-code-box">
            <?= Html::encode($plainCode) ?>
        </div>
    </div>

    <p>
        <?= Html::a('Перейти к деталям', ['view', 'id' => $model->id], ['class' => 'btn btn__blue']) ?>
        <?= Html::a('Вернуться к списку', ['index'], ['class' => 'btn btn__blue']) ?>
    </p>

</div>
