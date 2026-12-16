<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\LoginForm $model */

$this->title = 'Авторизация';
$this->params['breadcrumbs'][] = $this->title;

$emailError = $model->getFirstError('email');
$passwordError = $model->getFirstError('password');
?>
<div class="admin-login">
    <div class="admin-login__headline">
        <span class="admin-login__kicker">KiberOne</span>
        <h1 class="admin-login__title">Авторизация</h1>
        <p class="admin-login__subtitle">Вход администратора</p>
    </div>

    <?= Html::beginForm(['/pages/login'], 'post', ['class' => 'admin-login__form', 'autocomplete' => 'on']) ?>
        <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>

        <div class="admin-login__field<?= $emailError !== null && $emailError !== '' ? ' has-error' : '' ?>">
            <label class="admin-login__label" for="loginform-email">
                <?= Html::encode($emailError !== null && $emailError !== '' ? $emailError : 'Электронная почта') ?>
            </label>
            <?= Html::activeTextInput($model, 'email', [
                'id' => 'loginform-email',
                'class' => 'admin-login__input',
                'maxlength' => true,
                'placeholder' => 'name@example.com',
                'autofocus' => true,
                'autocomplete' => 'username',
                'aria-invalid' => $emailError !== null && $emailError !== '' ? 'true' : 'false',
            ]) ?>
        </div>

        <div class="admin-login__field<?= $passwordError !== null && $passwordError !== '' ? ' has-error' : '' ?>">
            <label class="admin-login__label" for="loginform-password">
                <?= Html::encode($passwordError !== null && $passwordError !== '' ? $passwordError : 'Пароль') ?>
            </label>
            <?= Html::activePasswordInput($model, 'password', [
                'id' => 'loginform-password',
                'class' => 'admin-login__input',
                'placeholder' => '••••••••',
                'autocomplete' => 'current-password',
                'aria-invalid' => $passwordError !== null && $passwordError !== '' ? 'true' : 'false',
            ]) ?>
        </div>

        <button type="submit" class="admin-login__submit">Войти</button>
    <?= Html::endForm() ?>

</div>
