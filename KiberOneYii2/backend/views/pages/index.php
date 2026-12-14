<?php

/** @var yii\web\View $this */

use yii\bootstrap5\Html;

/** @var \app\models\Admins|\app\models\Users|null $identity */
$identity = Yii::$app->user->identity;
$accountTitle = Yii::$app->user->isGuest
    ? 'Ученик'
    : ($identity instanceof \app\models\Admins && $identity->isSuperAdmin()
        ? 'Суперадминистратор'
        : 'Администратор');
$this->title = $accountTitle . ' - KiberOne Backend';
?>

<div class="f fdc faic fjcc h-100 g12 t-a-c">
    <?php if (!Yii::$app->user->isGuest && $identity): ?>
        <?php
        $avatar = $identity->avatar;
        $avatarUrl = null;
        if ($avatar) {
            $avatarFile = Yii::getAlias('@webroot') . '/' . $avatar;
            if (is_file($avatarFile) && file_exists($avatarFile)) {
                $avatarUrl = Yii::getAlias('@web') . '/' . $avatar;
            }
        }
        ?>
        <div class="avatar-wrapper">
            <?php if ($avatarUrl): ?>
                <img src="<?= $avatarUrl ?>" alt="Аватар администратора" class="admin-avatar" onerror="this.classList.add('is-hidden'); document.getElementById('placeholder-avatar').classList.remove('is-hidden');" />
                <div id="placeholder-avatar" class="admin-avatar admin-avatar-placeholder is-hidden">
                    <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg" class="admin-avatar-placeholder-svg">
                        <defs>
                            <linearGradient id="avatarGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="var(--accent-color)" />
                                <stop offset="100%" stop-color="var(--text-on-panel)" />
                            </linearGradient>
                        </defs>
                        <rect width="100" height="100" rx="7.5" fill="url(#avatarGrad)" />
                        <circle cx="50" cy="40" r="18" fill="var(--panel-bg)" opacity="0.9" />
                        <path d="M50,62 C32,62 25,74 25,82 C25,82 75,82 75,82 C75,74 68,62 50,62 Z" fill="var(--panel-bg)" opacity="0.9" />
                    </svg>
                </div>
            <?php else: ?>
                <div class="admin-avatar admin-avatar-placeholder">
                    <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg" class="admin-avatar-placeholder-svg">
                        <defs>
                            <linearGradient id="avatarGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="var(--accent-color)" />
                                <stop offset="100%" stop-color="var(--text-on-panel)" />
                            </linearGradient>
                        </defs>
                        <rect width="100" height="100" rx="7.5" fill="url(#avatarGrad)" />
                        <circle cx="50" cy="40" r="18" fill="var(--panel-bg)" opacity="0.9" />
                        <path d="M50,62 C32,62 25,74 25,82 C25,82 75,82 75,82 C75,74 68,62 50,62 Z" fill="var(--panel-bg)" opacity="0.9" />
                    </svg>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <h1><?= Yii::$app->user->isGuest || !$identity ? 'Ученик' : $identity->getFullName() ?>!</h1>
    <?php if (Yii::$app->user->isGuest): ?>
        <a class="btn btn__blue h-55" target="_blank" rel="noopener noreferrer" href="<?= Html::encode(Yii::$app->params['frontendUrlLocalVite'] ?? 'http://localhost:5173') ?>/">
            Дневник
        </a>
    <?php endif; ?>
    <p><?= Yii::$app->user->isGuest ? '' : 'Для редактирования данных выбери любой из пунктов.' ?></p>
</div>
