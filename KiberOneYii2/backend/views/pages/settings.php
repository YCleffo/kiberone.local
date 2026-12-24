<?php

use backend\services\settings\AdminPanelPreferences;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var array $settings */

$this->title = 'Настройки интерфейса KiberOne';
$themes = AdminPanelPreferences::themes();
$switches = [
    'enableAnimations' => ['Анимации интерфейса', false],
    'sidebarCollapsed' => ['Компактное меню', false],
    'hideLogo' => ['Показывать логотип', true],
    'hideProfile' => ['Показывать профиль', true],
];
$selects = [
    'pageSize' => ['Записей на страницу', array_combine(AdminPanelPreferences::PAGE_SIZES, AdminPanelPreferences::PAGE_SIZES)],
    'layoutContainer' => ['Ширина рабочей области', ['fluid' => 'На всю ширину', 'fixed' => 'Ограниченная']],
    'tableDensity' => ['Плотность таблиц', ['default' => 'Обычная', 'compact' => 'Компактная']],
];
?>

<div class="settings-container">
    <div class="settings-grid">
        <section class="settings-card settings-card--themes">
            <div class="card-header"><h3>Тема оформления</h3></div>
            <div class="card-body theme-selector-grid">
                <?php foreach ($themes as $id => $theme): ?>
                    <label class="theme-card-option">
                        <input type="radio" name="admin-theme" value="<?= Html::encode($id) ?>"
                               data-admin-setting="theme" class="sr-only" <?= $settings['theme'] === $id ? 'checked' : '' ?>>
                        <span class="theme-preview" data-preview-theme="<?= Html::encode($id) ?>">
                            <span class="theme-title"><?= Html::encode($theme['label']) ?></span>
                            <span class="theme-dots" aria-hidden="true"><span></span><span></span><span></span></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="settings-card">
            <div class="card-header"><h3>Интерфейс</h3></div>
            <div class="card-body settings-rows">
                <?php foreach (['uiRadius' => ['Скругления', 0, 24, 'px'], 'uiSpacing' => ['Отступы', 75, 125, '%']] as $key => [$label, $min, $max, $unit]): ?>
                    <label class="settings-row settings-row--range">
                        <span><?= Html::encode($label) ?></span>
                        <output data-admin-value="<?= $key ?>" data-unit="<?= $unit ?>"><?= (int)$settings[$key] ?><?= $unit ?></output>
                        <input type="range" min="<?= $min ?>" max="<?= $max ?>" step="1"
                               value="<?= (int)$settings[$key] ?>" data-admin-setting="<?= $key ?>">
                    </label>
                <?php endforeach; ?>
                <?php foreach ($switches as $key => [$label, $invert]): ?>
                    <label class="settings-row">
                        <span><?= Html::encode($label) ?></span>
                        <span class="drawer-switch">
                            <input type="checkbox" data-admin-setting="<?= $key ?>" <?= $invert ? 'data-invert="true"' : '' ?>
                                   <?= ($invert ? !$settings[$key] : $settings[$key]) ? 'checked' : '' ?>>
                            <span class="drawer-slider"></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="settings-card">
            <div class="card-header"><h3>Таблицы и рабочая область</h3></div>
            <div class="card-body settings-rows">
                <?php foreach ($selects as $key => [$label, $options]): ?>
                    <label class="settings-row">
                        <span><?= Html::encode($label) ?></span>
                        <?= Html::dropDownList($key, $settings[$key], $options, ['class' => 'settings-select', 'data-admin-setting' => $key, 'data-admin-dropdown' => true]) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </section>
        <button type="button" class="btn btn__secondary settings-reset" data-admin-reset>Сбросить настройки</button>
    </div>
</div>
