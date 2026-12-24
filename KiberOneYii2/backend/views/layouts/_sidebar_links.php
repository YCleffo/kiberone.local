<?php

use yii\helpers\Html;
use yii\helpers\Url;

/** @var array $sections */
/** @var callable $isActive */
?>
<?php foreach ($sections as $section => $items): ?>
    <div class="nav-section">
        <?php if ($section !== ''): ?>
            <div class="nav-section__label"><?= Html::encode($section) ?></div>
        <?php endif; ?>
        <?php foreach ($items as $id => $item): ?>
            <?php $active = $isActive($id); ?>
            <a href="<?= Html::encode(Url::to(['/' . $id])) ?>"
               data-section-id="<?= Html::encode($id) ?>"
               class="nav__link<?= $active ? ' active' : '' ?><?= !empty($item[2]) ? ' has-badge' : '' ?>"
               title="<?= Html::encode($item[0]) ?>"
               <?= $active ? 'aria-current="page"' : '' ?>>
                <span class="menu-icon" aria-hidden="true"><svg><use href="#icon-<?= Html::encode($item[1]) ?>"></use></svg></span>
                <span class="menu-label"><?= Html::encode($item[0]) ?></span>
                <?php if (!empty($item[2])): ?>
                    <span class="menu-badge"><?= (int)$item[2] ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
