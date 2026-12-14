<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;

/** @var yii\web\View $this */
/** @var app\models\LoginFormStudent $model */

$this->title = 'Авторизация';
$this->params['breadcrumbs'][] = $this->title;
?>

<?php $form = ActiveForm::begin([
    'options' => ['class' => 'auth-shell'],
]); ?>

<div class="auth-shell__headline">
    <h1 class="auth-shell__title">Авторизация</h1>
    <p class="auth-shell__subtitle">Вход ученика</p>
</div>

<?= $form->field($model, 'email')->textInput([
    'maxlength' => true,
    'placeholder' => 'Электронная почта',
    'autofocus' => true,
]) ?>

<?= $form->field($model, 'password')->passwordInput([
    'placeholder' => 'Пароль',
]) ?>

<div class="form-group auth-shell__actions">
    <?= Html::submitButton('Войти', ['class' => 'btn btn__blue w-100 h-55']) ?>
    <a href="<?= Yii::$app->urlManager->createUrl(['/pages/login']) ?>" class="btn btn__blue w-100 h-55">Администратор</a>
</div>

<?php ActiveForm::end(); ?>
