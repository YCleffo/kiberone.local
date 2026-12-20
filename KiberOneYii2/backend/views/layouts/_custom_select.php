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

    <select id="<?= Html::encode($id) ?>" name="<?= Html::encode($name) ?>" class="hidden-input" tabindex="-1" aria-hidden="true">
        <?php foreach ($options as $val => $label): ?>
            <option value="<?= Html::encode($val) ?>" <?= $selectedValue == $val ? 'selected' : '' ?>>
                <?= Html::encode($label) ?>
            </option>
        <?php endforeach; ?>
    </select>


    <button type="button" class="custom-select-trigger js-custom-select-trigger" role="combobox"
        aria-label="<?= Html::encode($title !== '' ? $title : 'Выберите значение') ?>"
        aria-expanded="false" aria-haspopup="listbox" aria-controls="<?= Html::encode($id) ?>-options"
        title="<?= Html::encode($title) ?>">
        <span><?= Html::encode(isset($options[$selectedValue]) ? $options[$selectedValue] : $selectedValue) ?></span>
        <svg class="custom-select-icon" aria-hidden="true">
            <use xlink:href="#icon-arrow-down"></use>
        </svg>
    </button>


    <div class="custom-select-options js-custom-select-options" id="<?= Html::encode($id) ?>-options" role="listbox">
        <?php $index = 0; foreach ($options as $val => $label): ?>
            <div class="custom-select-option <?= $selectedValue == $val ? 'is-selected' : '' ?>"
                id="<?= Html::encode($id) ?>-option-<?= $index++ ?>"
                role="option" aria-selected="<?= $selectedValue == $val ? 'true' : 'false' ?>"
                data-value="<?= Html::encode($val) ?>">
                <?= Html::encode($label) ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
