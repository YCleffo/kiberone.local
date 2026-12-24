<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var string $content */
/** @var bool|null $partial */

$controller = Yii::$app->controller;
$section = $controller->id === 'pages' && $controller->action?->id !== 'index' ? '' : $controller->id;
?>
<?php if (!empty($partial)): ?>
    <title><?= Html::encode($this->title) ?></title>
    <?php
    $pendingParents = 0;
    try {
        $pendingParents = (int) \app\models\Parents::find()->where(['status' => 'pending'])->count();
    } catch (\Throwable $exception) {
        Yii::warning(['event' => 'pending_parents_count_failed'], 'home-layout');
    }
    ?>
    <div hidden data-menu-counts="<?= Html::encode(\yii\helpers\Json::encode([
        'parents' => $pendingParents,
        'admin-notifications' => \app\models\AdminNotifications::unreadCount(),
    ])) ?>"></div>
<?php endif; ?>
<?= $this->render('_flash_stack') ?>
<div class="main-content-wrap f1 f" data-admin-section="<?= Html::encode($section) ?>">
    <?= $content ?>
</div>
