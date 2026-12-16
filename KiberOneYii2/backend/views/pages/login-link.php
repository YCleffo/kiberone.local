<?php

/** @var yii\web\View $this */
/** @var \app\models\Users $student */
/** @var string $url */
/** @var string $expiresAt */
/** @var int $expiresIn */
/** @var string $returnUrl */

use yii\helpers\Html;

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
            </div>
        </div>

        <div class="dashboard-alert dashboard-alert--warning">
            <strong>Ссылка одноразовая и персональная.</strong>
            <span>После первого открытия ученик сразу войдёт в дневник со всеми правами ученика на 14 дней, а ссылка перестанет работать. Не пересылайте её посторонним.</span>
        </div>

        <p class="migration-hint">
            Отправьте ссылку ученику в чат или откройте её на его ноутбуке. Если ссылка не сработала или истекла, вернитесь в список учеников/посещаемость и создайте новую — предыдущая неиспользованная ссылка будет автоматически отозвана.
        </p>
    </section>
</div>
