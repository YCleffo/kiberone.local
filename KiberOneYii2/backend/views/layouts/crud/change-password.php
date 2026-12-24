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
    <div class="crud-form">
        <?php $form = ActiveForm::begin(); ?>

        <div class="crud-field"><label class="crud-field-title" for="new-password-input">Новый пароль</label><div class="crud-password-control">
            <?= $form->field($model, 'newPassword')->textInput([
                'placeholder' => 'Введите пароль или сгенерируйте',
                'autocomplete' => 'off',
                'id' => 'new-password-input',
            ])->label(false) ?>
            <button type="button" class="btn btn__secondary" onclick="generatePassword()">Сгенерировать</button>
        </div></div>

        <script>
            function generatePassword() {
                var length = 12;
                var charset = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";
                var retVal = "";
                const values = crypto.getRandomValues(new Uint32Array(length));
                for (const value of values) {
                    retVal += charset.charAt(value % charset.length);
                }
                document.getElementById('new-password-input').value = retVal;
            }
        </script>

        <div class="crud-actions">
            <?= Html::submitButton('Сохранить', ['class' => 'btn btn__blue']) ?>
            <?= Html::a('Отмена', ['view', 'id' => Yii::$app->request->get('id')], ['class' => 'btn btn__secondary']) ?>
        </div>

        <?php ActiveForm::end(); ?>
    </div>
</div>
