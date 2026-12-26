<?php

/** @var yii\web\View $this */
/** @var string $content */

use backend\assets\AppAsset;
use backend\services\settings\AdminPanelPreferences;
use yii\bootstrap5\Html;

AppAsset::register($this);
yii\widgets\PjaxAsset::register($this);
yii\grid\GridViewAsset::register($this);
yii\widgets\ActiveFormAsset::register($this);

$cssUrl = static function (string $file): string {
    $path = \Yii::getAlias('@webroot/' . $file);

    return $file . (is_file($path) ? '?v=' . filemtime($path) : '');
};
$this->registerCssFile($cssUrl('css/fonts.css'), ['depends' => [AppAsset::class]]);
$this->registerCssFile($cssUrl('css/admin-tokens.css'), ['depends' => [AppAsset::class]]);
$this->registerCssFile($cssUrl('css/myStyle.css'), ['depends' => [AppAsset::class]]);
$this->registerCssFile($cssUrl('css/layout-home.css'), ['depends' => [AppAsset::class]]);
$this->registerCssFile($cssUrl('css/dashboard.css'), ['depends' => [AppAsset::class]]);
$this->registerCssFile($cssUrl('css/database.css'), ['depends' => [AppAsset::class]]);
$this->registerCssFile($cssUrl('css/admin-responsive.css'), ['depends' => [AppAsset::class]]);
$this->registerCssFile($cssUrl('css/auth-login.css'), ['depends' => [AppAsset::class]]);
$this->registerJsFile($cssUrl('js/layout-home.js'), ['depends' => [AppAsset::class], 'position' => \yii\web\View::POS_END]);
$this->registerJsFile($cssUrl('js/overlay-scrollbars.js'), ['depends' => [AppAsset::class], 'position' => \yii\web\View::POS_END]);

use app\models\AdminNotifications;
use app\models\Admins;
use app\models\Parents;
use backend\policies\AdminPanelAccessPolicy;

$unreadCount = AdminNotifications::unreadCount();
try {
    $pendingParentsCount = Parents::find()->where(['status' => 'pending'])->count();
} catch (\Throwable $exception) {
    Yii::warning(['event' => 'pending_parents_count_failed'], 'home-layout');
    $pendingParentsCount = 0;
}
$menuSections = [
    '' => [
        'pages' => ['Обзор', 'dashboard'],
    ],
    'Учебный процесс' => [
        'users' => ['Ученики', 'students'],
        'groups' => ['Группы', 'group'],
        'student-group-memberships' => ['Состав групп', 'membership'],
        'modules' => ['Модули', 'module'],
        'lessons' => ['Занятия', 'clock'],
        'attendance' => ['Посещаемость', 'attendance'],
        'homeworks' => ['Домашние задания', 'homework'],
        'homework-submissions' => ['Ответы на задания', 'homework-submission'],
        'student-typing-results' => ['Рекорды печати', 'keyboard'],
        'tasks' => ['Календарь', 'calendar'],
    ],
    'Участники' => [
        'admins' => ['Сотрудники', 'lk'],
        'admin-group' => ['Доступ к группам', 'admin-panel'],
        'parents' => ['Родители', 'parent', (int)$pendingParentsCount],
        'parent-student' => ['Связи с учениками', 'parent-link'],
        'parent-invites' => ['Приглашения', 'invite'],
    ],
    'Общение' => [
        'chat' => ['Чаты', 'chat'],
        'message' => ['Сообщения', 'send'],
        'message-status' => ['Статусы сообщений', 'check-double'],
        'admin-notifications' => ['Уведомления', 'bell', (int)$unreadCount],
    ],
    'Система' => [
        'database' => ['База данных', 'database'],
        'migrations' => ['Миграции', 'migrations'],
        'audit-events' => ['Журнал действий', 'activity'],
        'security-events' => ['Безопасность', 'shield'],
    ],
];

// Fetch current logged in user's photo/avatar path and backend settings
$avatarUrl = null;
$backendSettings = AdminPanelPreferences::current();
$themes = AdminPanelPreferences::themes();
$this->registerCss(AdminPanelPreferences::themeStyles());

$identity = Yii::$app->user->identity;
$currentAdmin = $identity instanceof Admins ? $identity : null;
if ($currentAdmin !== null) {
    if (!empty($currentAdmin->avatar) && file_exists(Yii::getAlias('@webroot/' . $currentAdmin->avatar))) {
        $avatarUrl = \backend\services\avatar\AvatarService::getThumbnailUrl($currentAdmin->avatar, 40);
    }
}

$adminPanelPolicy = new AdminPanelAccessPolicy();
$canBackendRoute = static function (string $controllerId, string $actionId = 'index', array $routeParams = []) use ($currentAdmin, $adminPanelPolicy): bool {
    return $currentAdmin instanceof Admins
        && $adminPanelPolicy->isRouteAllowed($currentAdmin, $controllerId, $actionId, $routeParams);
};
$roleLabel = static function (?string $role): string {
    $labels = [
        'superadmin' => 'Суперадминистратор',
        'super_admin' => 'Суперадминистратор',
        'admin' => 'Администратор',
        'tutor' => 'Тьютор',
        'assistant' => 'Помощник',
        'administrator' => 'Администратор',
        'Администратор' => 'Администратор',
        'Тьютор' => 'Тьютор',
        'Помощник' => 'Помощник',
    ];

    return $labels[$role ?? ''] ?? ($role ?: 'Администратор');
};
$logoutRoute = $currentAdmin instanceof Admins
    ? ['/pages/logout']
    : null;

foreach ($menuSections as $section => $items) {
    $menuSections[$section] = array_filter(
        $items,
        static fn(array $item, string $id): bool => $canBackendRoute($id, 'index'),
        ARRAY_FILTER_USE_BOTH
    );
    if ($menuSections[$section] === []) {
        unset($menuSections[$section]);
    }
}

$canOpenSettings = $canBackendRoute('pages', 'settings');
$profileRoute = ['/pages/index'];
if ($currentAdmin instanceof Admins) {
    $selfProfileRoute = ['/admins/me'];
    if ($canBackendRoute('admins', 'view', ['id' => (int)$currentAdmin->id])) {
        $profileRoute = $selfProfileRoute;
    } elseif ($canOpenSettings) {
        $profileRoute = ['/pages/settings'];
    }
}
$isAdminLoginRoute = Yii::$app->controller->route === 'pages/login';
$isLoginRoute = $isAdminLoginRoute;
$isMenuActive = static function (string $id): bool {
    $controller = Yii::$app->controller;
    if ($controller === null) {
        return false;
    }
    if ($id === 'pages') {
        return $controller->id === 'pages' && $controller->action !== null && $controller->action->id === 'index';
    }

    return $controller->id === $id;
};
?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<?php
$rootClasses = ['h-100'];
foreach (['sidebarCollapsed' => 'sidebar-collapsed', 'hideLogo' => 'hide-logo', 'hideProfile' => 'hide-profile'] as $setting => $class) {
    if ($backendSettings[$setting]) $rootClasses[] = $class;
}
if (!$backendSettings['enableAnimations']) $rootClasses[] = 'animations-disabled';
if ($backendSettings['tableDensity'] === 'compact') $rootClasses[] = 'table-density-compact';
if ($backendSettings['layoutContainer'] === 'fixed') $rootClasses[] = 'layout-fixed';
?>
<html lang="<?= Yii::$app->language ?>" class="<?= Html::encode(implode(' ', $rootClasses)) ?>"
      data-theme="<?= Html::encode($backendSettings['theme']) ?>"
      style="--ui-radius: <?= (int)$backendSettings['uiRadius'] ?>px; --ui-spacing-scale: <?= $backendSettings['uiSpacing'] / 100 ?>">

<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <?php $this->registerCsrfMetaTags() ?>
    <meta name="theme-color" content="<?= Html::encode($themes[$backendSettings['theme']]['tokens']['--surface-primary']) ?>">
    <title><?= Html::encode($this->title) ?></title>
    <?php $this->head() ?>

    <script>
        window.KiberOneSaveSettingsUrl = <?= \yii\helpers\Json::htmlEncode(Yii::$app->urlManager->createUrl(['/pages/save-settings'])) ?>;
        window.KiberOneAdminSettings = <?= \yii\helpers\Json::htmlEncode($backendSettings) ?>;
        window.KiberOneAdminDefaults = <?= \yii\helpers\Json::htmlEncode(AdminPanelPreferences::DEFAULTS) ?>;

        window.KiberOneDecorateCheckboxes = () => {
            const checkboxLabels = document.querySelectorAll('.checkbox-label-all, .checkbox-container');
            checkboxLabels.forEach((label) => {
                if (label.querySelector('.checkbox-icon')) return;

                const frame = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                frame.setAttribute('viewBox', '0 0 24 24');
                frame.setAttribute('aria-hidden', 'true');
                frame.setAttribute('focusable', 'false');
                frame.classList.add('checkbox-icon', 'checkbox-icon--frame');

                const frameUse = document.createElementNS('http://www.w3.org/2000/svg', 'use');
                frameUse.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', '#icon-checkbox-frame');
                frameUse.setAttribute('href', '#icon-checkbox-frame');
                frame.appendChild(frameUse);

                const check = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                check.setAttribute('viewBox', '0 0 24 24');
                check.setAttribute('aria-hidden', 'true');
                check.setAttribute('focusable', 'false');
                check.classList.add('checkbox-icon', 'checkbox-icon--check');

                const checkUse = document.createElementNS('http://www.w3.org/2000/svg', 'use');
                checkUse.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', '#icon-checkbox-check');
                checkUse.setAttribute('href', '#icon-checkbox-check');
                check.appendChild(checkUse);

                label.append(frame, check);
            });
        };
        document.addEventListener('DOMContentLoaded', window.KiberOneDecorateCheckboxes);
    </script>
</head>

<body id="body" class="<?= $isLoginRoute ? 'login' : '' ?><?= $isAdminLoginRoute ? ' login-admin' : '' ?>">
    <?php $this->beginBody() ?>
    <?= $this->render('_icon_sprite') ?>



    <div class="app-container">
        <header class="header" id="appHeader">

            <nav class="nav w-100" aria-label="Разделы панели управления">
                <?php if (!Yii::$app->user->isGuest): ?>

                    <a href="<?= Yii::$app->urlManager->createUrl(['/']) ?>" class="brand-header">
                        <div class="brand-logo">K</div>
                        <div class="f fdc">
                            <span class="brand-title">KiberOne</span>
                            <span class="brand-subtitle">Панель управления</span>
                        </div>
                    </a>


                    <a href="<?= Yii::$app->urlManager->createUrl($profileRoute) ?>" class="user-card" title="Профиль и настройки">
                        <div class="user-card__avatar">
                            <?php if ($avatarUrl): ?>
                                <img src="<?= Html::encode($avatarUrl) ?>" alt="" class="user-card__avatar-img" onerror="this.classList.add('is-hidden'); this.nextElementSibling.classList.remove('is-hidden');">
                                <svg class="user-card__avatar-icon is-hidden" stroke-width="1.5">
                                    <use xlink:href="#icon-lk"></use>
                                </svg>
                            <?php else: ?>
                                <svg class="user-card__avatar-icon" stroke-width="1.5">
                                    <use xlink:href="#icon-lk"></use>
                                </svg>
                            <?php endif; ?>
                        </div>
                        <div class="user-card__meta">
                            <span class="user-card__name"><?= Html::encode($currentAdmin->first_name . ' ' . $currentAdmin->last_name) ?></span>
                            <span class="user-card__role"><?= Html::encode($roleLabel($currentAdmin->role)) ?></span>
                        </div>
                    </a>
                <?php endif; ?>

                <div class="nav__links w-100">
                    <?php if (!Yii::$app->user->isGuest): ?>

                        <?= $this->render('_sidebar_links', ['sections' => $menuSections, 'isActive' => $isMenuActive]) ?>

                    <?php endif; ?>
                </div>
                <?php if (!Yii::$app->user->isGuest): ?>
                    <div class="nav__utilities">
                        <a href="<?= Html::encode(rtrim(Yii::$app->params['frontendUrl'], '/')) ?>/home" target="_blank" rel="noopener noreferrer" class="nav__link" title="Открыть дневник">
                            <span class="menu-icon"><svg>
                                    <use xlink:href="#icon-module"></use>
                                </svg></span>
                            <span class="menu-label">Дневник</span>
                        </a>

                        <?php if ($canOpenSettings): ?>
                            <button type="button" class="nav__link js-settings-toggle w-100" title="Настройки интерфейса">
                                <span class="menu-icon"><svg>
                                        <use xlink:href="#icon-settings"></use>
                                    </svg></span>
                                <span class="menu-label">Настройки</span>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($logoutRoute !== null): ?>
                    <?= Html::beginForm($logoutRoute, 'post', ['class' => 'sidebar-logout-form w-100']) ?>
                    <?= Html::submitButton(
                        '<span class="logout-btn-text">Выйти</span><span class="logout-btn-icon"><svg class="logout-btn-svg"><use xlink:href="#icon-logout"></use></svg></span>',
                        ['class' => 'btn btn__red btn__smal-14 w-100 logout-btn f faic fjcc g8', 'aria-label' => 'Выйти']
                    ) ?>
                    <?= Html::endForm() ?>
                <?php endif; ?>
            </nav>


            </header>

        <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>

        <button type="button" class="sidebar-fab" id="sidebarDrawerToggle" aria-expanded="false" aria-controls="appHeader" aria-label="Открыть меню">
            <span class="sidebar-fab__burger" aria-hidden="true"><span></span><span></span><span></span></span>
        </button>

        <script>
            (function() {
                const navLinks = document.querySelector('.nav__links');
                if (!navLinks) return;

                const storageKey = 'sidebarScroll';
                const updateNavScrollShadows = () => {
                    const maxScroll = navLinks.scrollHeight - navLinks.clientHeight;
                    navLinks.classList.toggle('is-scrolled-top', navLinks.scrollTop > 4);
                    navLinks.classList.toggle('is-scrolled-bottom', navLinks.scrollTop < maxScroll - 4);
                };
                const saveScroll = () => {
                    if (!navLinks.clientHeight) return;
                    try {
                        sessionStorage.setItem(storageKey, String(navLinks.scrollTop));
                    } catch {}
                };

                // Restore after the complete sidebar has been laid out, before the next paint.
                if (navLinks.clientHeight) {
                    try {
                        const saved = Number(sessionStorage.getItem(storageKey) ?? localStorage.getItem(storageKey));
                        if (Number.isFinite(saved) && saved >= 0) navLinks.scrollTop = saved;
                    } catch {}
                }
                updateNavScrollShadows();
                navLinks.addEventListener('scroll', () => {
                    saveScroll();
                    updateNavScrollShadows();
                }, { passive: true });
                navLinks.addEventListener('click', saveScroll, true);
                window.addEventListener('pagehide', saveScroll);
                window.addEventListener('resize', updateNavScrollShadows);
            })();
        </script>

        <main id="admin-content" role="main" class="main f" data-pjax-container>
            <?= $this->render('_main_content', ['content' => $content]) ?>
        </main>
    </div>


    <div class="settings-drawer" id="settingsDrawer">
        <div class="settings-drawer-backdrop" id="settingsDrawerBackdrop"></div>
        <div class="settings-drawer-content">
            <div class="settings-drawer-header">
                <h3>Настройки интерфейса</h3>
                <button type="button" class="settings-drawer-close" id="settingsDrawerClose" aria-label="Закрыть">
                    <svg class="settings-drawer-close-icon">
                        <use xlink:href="#icon-close-small"></use>
                    </svg>
                </button>
            </div>
            <div class="settings-drawer-body">


                <div class="settings-group">
                    <h4 class="settings-group-title">Тема оформления</h4>
                    <?php $themeSwatchTokens = ['--interactive-color', '--accent-color', '--surface-raised', '--surface-page', '--surface-hover', '--text-primary']; ?>
                    <select id="drawer-theme" name="drawer-theme" class="settings-select"
                            data-admin-setting="theme" data-admin-dropdown aria-label="Тема оформления">
                        <?php foreach ($themes as $id => $theme): ?>
                            <?php
                            $swatchColors = [];
                            foreach ($themeSwatchTokens as $token) {
                                if (!isset($theme['tokens'][$token])) continue;
                                $swatchColors[] = $theme['tokens'][$token];
                                if (count($swatchColors) === 3) break;
                            }
                            ?>
                            <option value="<?= Html::encode($id) ?>"
                                    data-swatches="<?= Html::encode(implode(';', $swatchColors)) ?>"
                                <?= $backendSettings['theme'] === $id ? 'selected' : '' ?>><?= Html::encode($theme['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>


                <div class="settings-group">
                    <h4 class="settings-group-title">Боковое меню</h4>

                    <div class="settings-option">
                        <div class="settings-option-info">
                            <span class="settings-option-label">Свернуть меню</span>
                            <span class="settings-option-desc">Оставить видимыми только иконки разделов</span>
                        </div>
                        <label class="drawer-switch">
                            <input type="checkbox" id="settingCollapseSidebar" data-admin-setting="sidebarCollapsed" <?= $backendSettings['sidebarCollapsed'] ? 'checked' : '' ?>>
                            <span class="drawer-slider"></span>
                        </label>
                    </div>

                    <div class="settings-option">
                        <div class="settings-option-info">
                            <span class="settings-option-label">Отображать логотип</span>
                            <span class="settings-option-desc">Показывать шапку KiberOne</span>
                        </div>
                        <label class="drawer-switch">
                            <input type="checkbox" id="settingShowLogo" data-admin-setting="hideLogo" data-invert="true" <?= !$backendSettings['hideLogo'] ? 'checked' : '' ?>>
                            <span class="drawer-slider"></span>
                        </label>
                    </div>

                    <div class="settings-option">
                        <div class="settings-option-info">
                            <span class="settings-option-label">Профиль администратора</span>
                            <span class="settings-option-desc">Отображать карточку в меню</span>
                        </div>
                        <label class="drawer-switch">
                            <input type="checkbox" id="settingShowProfile" data-admin-setting="hideProfile" data-invert="true" <?= !$backendSettings['hideProfile'] ? 'checked' : '' ?>>
                            <span class="drawer-slider"></span>
                        </label>
                    </div>
                </div>


                <div class="settings-group">
                    <h4 class="settings-group-title">Эффекты</h4>

                    <div class="settings-option">
                        <div class="settings-option-info">
                            <span class="settings-option-label">Анимации интерфейса</span>
                            <span class="settings-option-desc">Включить плавные переходы и эффекты</span>
                        </div>
                        <label class="drawer-switch">
                            <input type="checkbox" id="settingEnableAnimations" data-admin-setting="enableAnimations" <?= $backendSettings['enableAnimations'] ? 'checked' : '' ?>>
                            <span class="drawer-slider"></span>
                        </label>
                    </div>
                </div>


                <?php if ($canOpenSettings): ?>
                    <div class="settings-group settings-drawer-footer">
                        <a href="<?= Yii::$app->urlManager->createUrl(["/pages/settings"]) ?>" class="btn btn__blue w-100 f faic fjcc g8 settings-drawer-link">
                            <svg class="settings-drawer-link-icon">
                                <use xlink:href="#icon-settings"></use>
                            </svg>
                            <span>Все настройки</span>
                        </a>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </div>

    <dialog id="kiberAdminDialog" class="kiber-admin-dialog" aria-labelledby="kiberAdminDialogTitle" aria-describedby="kiberAdminDialogMessage">
        <form method="dialog" class="kiber-admin-dialog__card">
            <h2 id="kiberAdminDialogTitle">Подтверждение</h2>
            <p id="kiberAdminDialogMessage"></p>
            <div class="kiber-admin-dialog__actions">
                <button type="submit" value="cancel" class="btn kiber-admin-dialog__cancel" autofocus>Отмена</button>
                <button type="submit" value="confirm" class="btn btn__blue kiber-admin-dialog__confirm">Подтвердить</button>
            </div>
        </form>
    </dialog>

    <?php $this->endBody() ?>
</body>

</html>
<?php $this->endPage();
