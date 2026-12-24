<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\LoginForm $model */
/** @var string|null $challengeId */

$twoFactor = $challengeId !== null;
$this->title = $twoFactor ? 'Подтверждение входа' : 'Авторизация';
$this->params['breadcrumbs'][] = $this->title;

$emailError = $model->getFirstError('email');
$passwordError = $model->getFirstError('password');
$twoFactorError = $model->getFirstError('twoFactorCode');
$recoveryMode = $twoFactor && Yii::$app->request->post('recoveryMode') === '1';
?>
<div class="admin-login">
    <div class="admin-login__headline">
        <span class="admin-login__kicker">KiberOne</span>
        <h1 class="admin-login__title"><?= Html::encode($this->title) ?></h1>
        <p class="admin-login__subtitle"><?= $twoFactor ? 'Введите код из приложения-аутентификатора.' : 'Вход администратора' ?></p>
    </div>

    <?php if ($twoFactorError): ?>
        <p class="admin-login__error" role="alert"><?= Html::encode($twoFactorError) ?></p>
    <?php endif; ?>

    <?php if (!$twoFactor): ?>
        <?= Html::beginForm(['/pages/login'], 'post', ['class' => 'admin-login__form', 'autocomplete' => 'on']) ?>
            <div class="admin-login__field<?= $emailError ? ' has-error' : '' ?>">
                <label class="admin-login__label" for="loginform-email">
                    <?= Html::encode($emailError ?: 'Электронная почта') ?>
                </label>
                <?= Html::activeTextInput($model, 'email', [
                    'id' => 'loginform-email',
                    'class' => 'admin-login__input',
                    'maxlength' => true,
                    'placeholder' => 'name@example.com',
                    'autofocus' => true,
                    'autocomplete' => 'username',
                    'aria-invalid' => $emailError ? 'true' : 'false',
                ]) ?>
            </div>

            <div class="admin-login__field<?= $passwordError ? ' has-error' : '' ?>">
                <label class="admin-login__label" for="loginform-password">
                    <?= Html::encode($passwordError ?: 'Пароль') ?>
                </label>
                <?= Html::activePasswordInput($model, 'password', [
                    'id' => 'loginform-password',
                    'class' => 'admin-login__input',
                    'placeholder' => '••••••••',
                    'autocomplete' => 'current-password',
                    'value' => '',
                    'aria-invalid' => $passwordError ? 'true' : 'false',
                ]) ?>
            </div>

            <button type="submit" class="admin-login__submit">Войти</button>
        <?= Html::endForm() ?>
    <?php else: ?>
        <?= Html::beginForm(['/pages/login'], 'post', ['class' => 'admin-login__form', 'data-admin-otp-form' => true]) ?>
            <?= Html::hiddenInput(Html::getInputName($model, 'challengeId'), $challengeId) ?>
            <div class="admin-login__field<?= $twoFactorError && !$recoveryMode ? ' has-error' : '' ?>">
                <label class="admin-login__label" for="loginform-twofactorcode" id="admin-otp-label">Код подтверждения</label>
                <?= Html::activeTextInput($model, 'twoFactorCode', [
                    'id' => 'loginform-twofactorcode',
                    'class' => 'admin-login__input',
                    'inputmode' => 'numeric',
                    'autocomplete' => 'one-time-code',
                    'maxlength' => 6,
                    'pattern' => '[0-9]{6}',
                    'required' => true,
                    'autofocus' => !$recoveryMode,
                    'data-otp-value' => true,
                    'value' => '',
                ]) ?>
                <div class="admin-login__code-boxes" role="group" aria-labelledby="admin-otp-label" data-otp-boxes hidden>
                    <?php for ($index = 1; $index <= 6; $index++): ?>
                        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6"
                               class="admin-login__code-box" autocomplete="<?= $index === 1 ? 'one-time-code' : 'off' ?>"
                               aria-label="Цифра <?= $index ?> из 6">
                    <?php endfor; ?>
                </div>
            </div>
            <button type="submit" class="admin-login__submit">Подтвердить</button>
        <?= Html::endForm() ?>

        <details class="admin-login__recovery" <?= $recoveryMode ? 'open' : '' ?>>
            <summary>Использовать резервный код</summary>
            <?= Html::beginForm(['/pages/login'], 'post', ['class' => 'admin-login__form']) ?>
                <?= Html::hiddenInput(Html::getInputName($model, 'challengeId'), $challengeId) ?>
                <?= Html::hiddenInput('recoveryMode', '1') ?>
                <div class="admin-login__field<?= $twoFactorError && $recoveryMode ? ' has-error' : '' ?>">
                    <label class="admin-login__label" for="loginform-recovery-code">Резервный код</label>
                    <?= Html::activeTextInput($model, 'twoFactorCode', [
                        'id' => 'loginform-recovery-code',
                        'class' => 'admin-login__input',
                        'autocomplete' => 'off',
                        'maxlength' => 128,
                        'required' => true,
                        'autofocus' => $recoveryMode,
                        'value' => '',
                    ]) ?>
                </div>
                <button type="submit" class="admin-login__submit">Подтвердить резервным кодом</button>
            <?= Html::endForm() ?>
        </details>

        <?= Html::beginForm(['/pages/login'], 'post', ['class' => 'admin-login__form']) ?>
            <button type="submit" name="cancelTwoFactor" value="1" class="btn btn__secondary">Назад</button>
        <?= Html::endForm() ?>
    <?php endif; ?>
</div>

<?php if ($twoFactor): ?>
<?php $this->registerJs(<<<'JS'
(() => {
    const form = document.querySelector('[data-admin-otp-form]');
    const value = form?.querySelector('[data-otp-value]');
    const boxes = form?.querySelector('[data-otp-boxes]');
    if (!value || !boxes) return;

    const cells = [...boxes.querySelectorAll('input')];
    const sync = () => { value.value = cells.map(cell => cell.value).join(''); };
    const focusCell = index => {
        cells[index]?.focus();
        cells[index]?.select();
    };
    const fill = (index, text) => {
        const digits = text.replace(/\D/g, '').slice(0, cells.length);
        if (!digits) return;
        const start = digits.length === cells.length ? 0 : index;
        Array.from(digits).forEach((digit, offset) => {
            if (cells[start + offset]) cells[start + offset].value = digit;
        });
        sync();
        focusCell(Math.min(start + digits.length, cells.length - 1));
    };

    cells.forEach((cell, index) => {
        cell.addEventListener('focus', () => cell.select());
        cell.addEventListener('input', () => {
            const entered = cell.value;
            cell.value = '';
            if (entered) fill(index, entered);
            else sync();
        });
        cell.addEventListener('paste', event => {
            event.preventDefault();
            fill(index, event.clipboardData?.getData('text') || '');
        });
        cell.addEventListener('keydown', event => {
            if (event.key === 'Backspace' && !cell.value && index > 0) {
                event.preventDefault();
                cells[index - 1].value = '';
                sync();
                focusCell(index - 1);
            } else if (event.key === 'ArrowLeft' && index > 0) {
                event.preventDefault();
                focusCell(index - 1);
            } else if (event.key === 'ArrowRight' && index < cells.length - 1) {
                event.preventDefault();
                focusCell(index + 1);
            }
        });
    });

    form.addEventListener('submit', event => {
        sync();
        const empty = cells.findIndex(cell => !cell.value);
        if (empty !== -1) {
            event.preventDefault();
            focusCell(empty);
        }
    });
    value.required = false;
    value.removeAttribute('pattern');
    value.type = 'hidden';
    value.classList.add('is-hidden');
    boxes.hidden = false;
    if (!document.querySelector('.admin-login__recovery[open]')) focusCell(0);
})();
JS); ?>
<?php endif; ?>
