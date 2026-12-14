<?php

use yii\helpers\Html;

/** @var string|null $emptyTitle */
/** @var string|null $emptyText */
/** @var string|null $emptyIcon */

$emptyTitle = $emptyTitle ?? 'Тут пока пусто';
$emptyText = $emptyText ?? 'Записи ещё не добавлены';
$emptyIcon = $emptyIcon ?? 'icon-empty-list';
?>

<div class="index-empty-state f fdc faic fjcc g20 h-100 f-g-1">
    <svg class="index-empty-state__icon" aria-hidden="true" focusable="false">
        <use xlink:href="#<?= Html::encode($emptyIcon) ?>"></use>
    </svg>
    <div class="index-empty-state__copy f fdc faic g6">
        <p class="index-empty-state__title"><?= Html::encode($emptyTitle) ?></p>
        <p class="index-empty-state__text"><?= Html::encode($emptyText) ?></p>
    </div>
</div>
