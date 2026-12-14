<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var string $id */
/** @var string $name */
/** @var array $options */
/** @var mixed $selectedValue */
/** @var string $title */
/** @var string $containerClass */

if (!isset($selectedValue)) {
    $selectedValue = 50;
}
if (!isset($title)) {
    $title = '';
}
if (!isset($containerClass)) {
    $containerClass = '';
}
?>


<div class="custom-select-container <?= Html::encode($containerClass) ?>" data-select-id="<?= Html::encode($id) ?>">

    <select id="<?= Html::encode($id) ?>" name="<?= Html::encode($name) ?>" class="hidden-input">
        <?php foreach ($options as $val => $label): ?>
            <option value="<?= Html::encode($val) ?>" <?= $selectedValue == $val ? 'selected' : '' ?>>
                <?= Html::encode($label) ?>
            </option>
        <?php endforeach; ?>
    </select>


    <div class="custom-select-trigger js-custom-select-trigger"
        title="<?= Html::encode($title) ?>">
        <span><?= Html::encode(isset($options[$selectedValue]) ? $options[$selectedValue] : $selectedValue) ?></span>
        <svg class="custom-select-icon">
            <use xlink:href="#icon-arrow-down"></use>
        </svg>
    </div>


    <div class="custom-select-options js-custom-select-options">
        <?php foreach ($options as $val => $label): ?>
            <div class="custom-select-option <?= $selectedValue == $val ? 'is-selected' : '' ?>"
                data-value="<?= Html::encode($val) ?>">
                <?= Html::encode($label) ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
