<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var array $settings */

$this->title = 'Настройки интерфейса KiberOne';
?>

<div class="settings-container animate-fade-in">
    <div class="index-page-heading">
        <h1 class="index-title">Настройки интерфейса</h1>
    </div>
    <div class="settings-form">

        <div class="settings-grid">

            <div class="settings-card">
                <div class="card-header">
                    <h3>Тема и оформление</h3>
                </div>
                <div class="card-body">
                    <div class="settings-field">
                        <label class="field-label">Выберите тему оформления</label>
                        <div class="theme-selector-grid">
                            <label class="theme-card-option">
                                <input type="radio" name="Settings[theme]" value="light" <?= $settings['theme'] === 'light' ? 'checked' : '' ?> class="sr-only">
                                <div class="theme-preview light">
                                    <span class="theme-title">Светлая</span>
                                    <div class="theme-dots">
                                        <span class="theme-dot--main"></span>
                                        <span class="theme-dot--light"></span>
                                    </div>
                                </div>
                            </label>
                            <label class="theme-card-option">
                                <input type="radio" name="Settings[theme]" value="dark" <?= $settings['theme'] === 'dark' ? 'checked' : '' ?> class="sr-only">
                                <div class="theme-preview dark">
                                    <span class="theme-title">Тёмная</span>
                                    <div class="theme-dots">
                                        <span class="theme-dot--main"></span>
                                        <span class="theme-dot--dark"></span>
                                    </div>
                                </div>
                            </label>
                            <label class="theme-card-option">
                                <input type="radio" name="Settings[theme]" value="darkPurple" <?= $settings['theme'] === 'darkPurple' ? 'checked' : '' ?> class="sr-only">
                                <div class="theme-preview berry">
                                    <span class="theme-title">Ягодная</span>
                                    <div class="theme-dots">
                                        <span class="theme-dot--berry-main"></span>
                                        <span class="theme-dot--berry"></span>
                                    </div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div class="settings-divider"></div>

                    <div class="settings-toggle-field">
                        <div class="toggle-info">
                            <span class="toggle-label">Анимации интерфейса</span>
                            <span class="toggle-desc">Включить плавные переходы и эффекты при наведении</span>
                        </div>
                        <label class="drawer-switch">
                            <input type="hidden" name="Settings[enableAnimations]" value="0">
                            <input type="checkbox" name="Settings[enableAnimations]" value="1" <?= $settings['enableAnimations'] ? 'checked' : '' ?>>
                            <span class="drawer-slider"></span>
                        </label>
                    </div>
                </div>
            </div>


            <div class="settings-card">
                <div class="card-header">
                    <h3>Боковое меню</h3>
                </div>
                <div class="card-body">
                    <div class="settings-toggle-field">
                        <div class="toggle-info">
                            <span class="toggle-label">Свернуть меню</span>
                            <span class="toggle-desc">Оставить видимыми только компактные иконки разделов</span>
                        </div>
                        <label class="drawer-switch">
                            <input type="hidden" name="Settings[sidebarCollapsed]" value="0">
                            <input type="checkbox" name="Settings[sidebarCollapsed]" value="1" <?= $settings['sidebarCollapsed'] ? 'checked' : '' ?>>
                            <span class="drawer-slider"></span>
                        </label>
                    </div>

                    <div class="settings-divider"></div>

                    <div class="settings-toggle-field">
                        <div class="toggle-info">
                            <span class="toggle-label">Отображать логотип</span>
                            <span class="toggle-desc">Показывать фирменную шапку KiberOne</span>
                        </div>
                        <label class="drawer-switch">
                            <input type="hidden" name="Settings[hideLogo]" value="1">
                            <input type="checkbox" name="Settings[hideLogo]" value="0" <?= !$settings['hideLogo'] ? 'checked' : '' ?>>
                            <span class="drawer-slider"></span>
                        </label>
                    </div>

                    <div class="settings-divider"></div>

                    <div class="settings-toggle-field">
                        <div class="toggle-info">
                            <span class="toggle-label">Профиль администратора</span>
                            <span class="toggle-desc">Показывать карточку профиля в меню</span>
                        </div>
                        <label class="drawer-switch">
                            <input type="hidden" name="Settings[hideProfile]" value="1">
                            <input type="checkbox" name="Settings[hideProfile]" value="0" <?= !$settings['hideProfile'] ? 'checked' : '' ?>>
                            <span class="drawer-slider"></span>
                        </label>
                    </div>
                </div>
            </div>


            <div class="settings-card">
                <div class="card-header">
                    <h3>Рабочая область и таблицы</h3>
                </div>
                <div class="card-body">
                    <div class="settings-field">
                        <label class="field-label">Ширина рабочей области</label>
                        <?= $this->render('../layouts/_custom_select', [
                            'id' => 'settings-layoutcontainer',
                            'name' => 'Settings[layoutContainer]',
                            'options' => [
                                'fluid' => 'На всю ширину',
                                'fixed' => 'Ограниченная по ширине',
                            ],
                            'selectedValue' => $settings['layoutContainer'],
                            'title' => 'Ширина рабочей области',
                            'containerClass' => 'custom-select-full'
                        ]) ?>
                        <span class="field-desc">Определяет, растягивать ли страницы на всю доступную ширину монитора.</span>
                    </div>

                    <div class="settings-divider"></div>

                    <div class="settings-field">
                        <label class="field-label">Плотность отступов таблиц</label>
                        <?= $this->render('../layouts/_custom_select', [
                            'id' => 'settings-tabledensity',
                            'name' => 'Settings[tableDensity]',
                            'options' => [
                                'default' => 'Обычные отступы',
                                'compact' => 'Компактные отступы',
                            ],
                            'selectedValue' => $settings['tableDensity'],
                            'title' => 'Плотность отступов таблицы',
                            'containerClass' => 'custom-select-full'
                        ]) ?>
                        <span class="field-desc">Полезно для просмотра больших объемов данных без лишней прокрутки.</span>
                    </div>
                </div>
            </div>


        </div>

    </div>
</div>



<?php
$this->registerJs(
    <<<JS
    // Premium Real-time AJAX Autosave System for KiberOne Settings Page
    $(document).ready(function() {
        const saveUrl = window.KiberOneSaveSettingsUrl || '/pages/save-settings';
        const csrfToken = $('meta[name="csrf-token"]').attr('content');

        function ajaxSave(data) {
            fetch(saveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify(data)
            })
            .then(res => res.json())
            .then(resData => {
                if (resData.status === 'success') {
                    window.KiberOneToast('Настройки сохранены');
                } else {
                    console.warn('Автосохранение не выполнено:', resData.message);
                    window.KiberOneToast('Ошибка автосохранения: ' + (resData.message || 'не удалось сохранить настройки'), 'error');
                }
            })
            .catch(err => {
                console.error('Ошибка автосохранения:', err);
                window.KiberOneToast('Ошибка автосохранения: соединение потеряно', 'error');
            });
        }

        // Listen to Theme changes
        $('.theme-card-option input[type="radio"]').on('change', function() {
            if ($(this).is(':checked')) {
                const themeVal = $(this).val();
                
                // Trigger global theme change to update DOM immediately and sync drawer
                if (typeof window.applyTheme === 'function') {
                    window.applyTheme(themeVal, true);
                } else {
                    document.documentElement.setAttribute('data-theme', themeVal);
                    localStorage.setItem('kiberone-admin-theme', themeVal);
                    ajaxSave({ theme: themeVal });
                }
            }
        });

        // Listen to Checkbox switches
        $('.drawer-switch input[type="checkbox"]').on('change', function() {
            const name = $(this).attr('name');
            const checked = $(this).is(':checked');
            
            if (name.includes('enableAnimations')) {
                const disable = !checked;
                localStorage.setItem('kiberone-admin-animations-disabled', disable);
                document.documentElement.classList.toggle('animations-disabled', disable);
                ajaxSave({ enableAnimations: checked });
                
                // Sync settings drawer checkbox
                const drawerChk = $('#settingEnableAnimations');
                if (drawerChk.length) drawerChk.prop('checked', checked);
            } 
            else if (name.includes('sidebarCollapsed')) {
                localStorage.setItem('kiberone-admin-sidebar-collapsed', checked);
                document.documentElement.classList.toggle('sidebar-collapsed', checked);
                ajaxSave({ sidebarCollapsed: checked });
                
                const drawerChk = $('#settingCollapseSidebar');
                if (drawerChk.length) drawerChk.prop('checked', checked);
            }
            else if (name.includes('hideLogo')) {
                const hide = !checked;
                localStorage.setItem('kiberone-admin-hide-logo', hide);
                document.documentElement.classList.toggle('hide-logo', hide);
                ajaxSave({ hideLogo: hide });
                
                const drawerChk = $('#settingShowLogo');
                if (drawerChk.length) drawerChk.prop('checked', checked);
            }
            else if (name.includes('hideProfile')) {
                const hide = !checked;
                localStorage.setItem('kiberone-admin-hide-profile', hide);
                document.documentElement.classList.toggle('hide-profile', hide);
                ajaxSave({ hideProfile: hide });
                
                const drawerChk = $('#settingShowProfile');
                if (drawerChk.length) drawerChk.prop('checked', checked);
            }
        });

        // Listen to hidden original selects
        $('select').on('change', function() {
            const name = $(this).attr('name');
            const val = $(this).val();
            
            if (name.includes('layoutContainer')) {
                const isFixed = val === 'fixed';
                localStorage.setItem('kiberone-admin-layout-container', val);
                document.documentElement.classList.toggle('layout-fixed', isFixed);
                ajaxSave({ layoutContainer: val });
            }
            else if (name.includes('tableDensity')) {
                const isCompact = val === 'compact';
                localStorage.setItem('kiberone-admin-table-density', val);
                document.documentElement.classList.toggle('table-density-compact', isCompact);
                ajaxSave({ tableDensity: val });
            }
        });
    });
JS,
    \yii\web\View::POS_END
);
?>
