<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;

/** @var yii\web\View $this */
/** @var yii\base\Model $model */
/** @var string|null $title */

$this->title = $title ?? 'Изменить пароль';
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="crud-change-password scroll__form__update__create">
    <h1 class="crud-page-title"><?= Html::encode($this->title) ?></h1>

    <div class="crud-form">
        <?php $form = ActiveForm::begin(); ?>

        <div class="f fdc g6 crud-actions">
            <?= $form->field($model, 'newPassword')->textInput([
                'placeholder' => 'Введите пароль или сгенерируйте',
                'autocomplete' => 'off',
                'id' => 'new-password-input',
            ])->label(false) ?>
            <button type="button" class="btn btn__blue" onclick="generatePassword()" style="height: 42px;">Сгенерировать</button>
        </div>

        <script>
            function generatePassword() {
                var length = 12;
                var charset = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";
                var retVal = "";
                for (var i = 0, n = charset.length; i < length; ++i) {
                    retVal += charset.charAt(Math.floor(Math.random() * n));
                }
                document.getElementById('new-password-input').value = retVal;
            }
        </script>

        <div class="crud-actions f g6 w-100">
            <div class="form-group w-100">
                <?= Html::submitButton('Сохранить', ['class' => 'btn btn__blue f-g-1 w-100']) ?>
            </div>
            <div class="form-group w-100">
                <?= Html::a('Отмена', ['index'], ['class' => 'btn btn__blue w-100']) ?>
            </div>
        </div>

        <?php ActiveForm::end(); ?>
    </div>
</div>
