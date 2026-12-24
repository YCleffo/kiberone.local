<?php

/** @var yii\web\View $this */
/** @var \app\models\Users $student */
/** @var string $url */
/** @var string $expiresAt */
/** @var int $expiresIn */
/** @var string $returnUrl */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\View;

$this->title = 'Ссылка для входа — KiberOne Backend';
$expiresLabel = date('d.m.Y H:i', strtotime($expiresAt) ?: time());
$minutes = (int)round($expiresIn / 60);
?>
<div class="admin-dashboard dashboard-page login-link-result-page">
    <div class="dashboard-actions-bar">
        <a class="btn btn__blue" href="<?= Html::encode($returnUrl) ?>">Вернуться</a>
    </div>

    <section class="dashboard-card login-link-card">
        <p class="dashboard-empty-text">
            Ученик: <strong><?= Html::encode($student->getFullName()) ?></strong> (ID <?= (int)$student->id ?>).
            Ссылка одноразовая, действует до <?= Html::encode($expiresLabel) ?>
            <?= $minutes > 0 ? '(около ' . $minutes . ' мин)' : '' ?>.
        </p>
        <div class="login-link-field">
            <label class="login-link-field__label" for="student-login-link-url">Ссылка для входа на ноутбуке ученика</label>
            <div class="login-link-field__row">
                <input id="student-login-link-url" class="login-link-input" type="text" readonly value="<?= Html::encode($url) ?>">
                <button type="button" class="btn btn__blue login-link-copy-btn" data-copy-target="#student-login-link-url">Скопировать</button>
                <?= Html::beginForm(['users/login-link'], 'post', ['class' => 'login-link-refresh-form']) ?>
                <?= Html::hiddenInput('student_id', (int)$student->id) ?>
                <?= Html::hiddenInput('return', $returnUrl) ?>
                <button type="submit" class="btn btn__secondary login-link-refresh-btn">Обновить ссылку</button>
                <?= Html::endForm() ?>
            </div>
        </div>

        <div class="login-link-qr-row">
            <div id="loginLinkQr" class="login-link-qr" data-qr-value="<?= Html::encode($url) ?>" role="img" aria-label="QR-код ссылки для входа"></div>
        </div>
    </section>
</div>
<?php
// QR-код строится отдельным ESM-модулем (registerJs не поддерживает import).
$this->registerJsFile(
    Yii::$app->request->getBaseUrl() . '/js/login-link-qr.js',
    ['position' => View::POS_END, 'type' => 'module']
);
?>