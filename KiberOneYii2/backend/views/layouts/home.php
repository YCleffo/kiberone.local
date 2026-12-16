<?php

/** @var yii\web\View $this */
/** @var string $content */

use backend\assets\AppAsset;
use yii\bootstrap5\Html;

AppAsset::register($this);

$this->registerCssFile('@web/css/layout-home.css', ['depends' => [AppAsset::class]]);
$this->registerCssFile('@web/css/dashboard.css', ['depends' => [AppAsset::class]]);
$this->registerCssFile('@web/css/database.css', ['depends' => [AppAsset::class]]);
$this->registerCssFile('@web/css/admin-responsive.css', ['depends' => [AppAsset::class]]);
$this->registerCssFile('@web/css/auth-login.css', ['depends' => [AppAsset::class]]);
$this->registerJsFile('@web/js/layout-home.js', ['depends' => [AppAsset::class], 'position' => \yii\web\View::POS_END]);

use app\models\AdminNotifications;
use app\models\Admins;
use app\models\Parents;
use backend\policies\AdminPanelAccessPolicy;

// Dynamic Controller Menu scanner script with unified premium SVG iconography
$unreadCount = AdminNotifications::unreadCount();
try {
    $pendingParentsCount = Parents::find()->where(['status' => 'pending'])->count();
} catch (\Throwable $exception) {
    Yii::warning(['event' => 'pending_parents_count_failed'], 'home-layout');
    $pendingParentsCount = 0;
}
$menuItems = [
    'pages' => [
        'label' => 'Обзор',
        'icon' => '<svg><use xlink:href="#icon-dashboard"></use></svg>'
    ],
    'migrations' => [
        'label' => 'Миграции',
        'icon' => '<svg><use xlink:href="#icon-migrations"></use></svg>'
    ],
    'database' => [
        'label' => 'База данных',
        'icon' => '<svg><use xlink:href="#icon-database"></use></svg>'
    ],
    'users' => [
        'label' => 'Ученики',
        'icon' => '<svg><use xlink:href="#icon-students"></use></svg>'
    ],
    'groups' => [
        'label' => 'Группы',
        'icon' => '<svg><use xlink:href="#icon-group"></use></svg>'
    ],
    'student-group-memberships' => [
        'label' => 'Состав групп',
        'icon' => '<svg><use xlink:href="#icon-students"></use></svg>'
    ],
    'admin-group' => [
        'label' => 'Доступы',
        'icon' => '<svg><use xlink:href="#icon-admin-panel"></use></svg>'
    ],
    'admins' => [
        'label' => 'Админы',
        'icon' => '<svg><use xlink:href="#icon-lk"></use></svg>'
    ],
    'modules' => [
        'label' => 'Модули',
        'icon' => '<svg><use xlink:href="#icon-module"></use></svg>'
    ],
    'tasks' => [
        'label' => 'Задачи',
        'icon' => '<svg><use xlink:href="#icon-calendar"></use></svg>'
    ],
    'lessons' => [
        'label' => 'Занятия',
        'icon' => '<svg><use xlink:href="#icon-clock"></use></svg>'
    ],
    'attendance' => [
        'label' => 'Посещ.',
        'icon' => '<svg><use xlink:href="#icon-attendance"></use></svg>'
    ],
    'typing-records' => [
        'label' => 'Рекорды',
        'icon' => '<svg><use xlink:href="#icon-module"></use></svg>'
    ],
    'chat' => [
        'label' => 'Чаты',
        'icon' => '<svg><use xlink:href="#icon-chat"></use></svg>'
    ],
    'message' => [
        'label' => 'Сообщения',
        'icon' => '<svg><use xlink:href="#icon-chat"></use></svg>'
    ],
    'trainers' => [
        'label' => 'Тьюторы',
        'icon'  => '<svg><use xlink:href="#icon-lk"></use></svg>'
    ],
    'message-status' => [
        'label' => 'Статусы',
        'icon'  => '<svg><use xlink:href="#icon-chat"></use></svg>'
    ],
    'parents' => [
        'label' => 'Родители',
        'icon'  => '<svg><use xlink:href="#icon-parent"></use></svg>',
        'badge' => $pendingParentsCount > 0 ? $pendingParentsCount : null,
    ],
    'parent-student' => [
        'label' => 'Связи',
        'icon'  => '<svg><use xlink:href="#icon-parent-link"></use></svg>'
    ],
    'trainer-notes' => [
        'label' => 'Заметки',
        'icon'  => '<svg><use xlink:href="#icon-notes"></use></svg>'
    ],
    'admin-notifications' => [
        'label' => 'Уведомл.',
        'icon'  => '<svg><use xlink:href="#icon-bell"></use></svg>',
        'badge' => $unreadCount > 0 ? $unreadCount : null,
    ],
    'parent-invites' => [
        'label' => 'Инвайты',
        'icon'  => '<svg><use xlink:href="#icon-invite"></use></svg>'
    ],
    'homeworks' => [
        'label' => 'ДЗ',
        'icon'  => '<svg><use xlink:href="#icon-homework"></use></svg>'
    ],
    'homework-submissions' => [
        'label' => 'Ответы ДЗ',
        'icon'  => '<svg><use xlink:href="#icon-homework-submission"></use></svg>'
    ],
    'audit-events' => [
        'label' => 'Аудит',
        'icon'  => '<svg><use xlink:href="#icon-notes"></use></svg>'
    ],
    'security-events' => [
        'label' => 'Безопасн.',
        'icon'  => '<svg><use xlink:href="#icon-notes"></use></svg>'
    ],
];

try {
    $controllerFiles = glob(Yii::getAlias('@backend/controllers/') . '*Controller.php');
    if ($controllerFiles) {
        foreach ($controllerFiles as $file) {
            $filename = basename($file, '.php');
            if (in_array($filename, ['SiteController', 'ApiHomeworkController', 'PagesController', 'AdminNotificationsController', 'ParentInvitesController', 'AdminWebController', 'AdminCrudController'])) {
                continue;
            }

            $controllerId = ltrim(preg_replace('/[A-Z]/', '-$0', basename($file, 'Controller.php')), '-');
            $controllerId = strtolower($controllerId);

            if (!isset($menuItems[$controllerId])) {
                $humanName = preg_replace('/[A-Z]/', ' $0', basename($file, 'Controller.php'));
                $menuItems[$controllerId] = [
                    'label' => trim($humanName),
                    'icon' => '<svg><use xlink:href="#icon-task"></use></svg>'
                ];
            }
        }
    }
} catch (\Exception $e) {
    // Fail-safe default if glob fails
}

// Fetch current logged in user's photo/avatar path and backend settings
$avatarUrl = null;
$backendSettings = [
    'theme' => 'light',
    'sidebarCollapsed' => false,
    'hideLogo' => false,
    'hideProfile' => false,
    'enableAnimations' => true,
    'tableDensity' => 'default',
    'layoutContainer' => 'fluid',
    'defaultLanding' => 'index',
];

$identity = Yii::$app->user->identity;
$currentAdmin = $identity instanceof Admins ? $identity : null;
if ($currentAdmin !== null) {
    if (!empty($currentAdmin->avatar) && file_exists(Yii::getAlias('@webroot/' . $currentAdmin->avatar))) {
        $avatarUrl = \backend\services\avatar\AvatarService::getThumbnailUrl($currentAdmin->avatar, 40);
    }

    $dbSettings = (new \backend\services\settings\SettingsService())->load(
        \backend\components\auth\PrincipalResolver::ACTOR_STAFF,
        (int)$currentAdmin->id,
        \backend\services\settings\SettingsService::SCOPE_ADMIN_PANEL
    );
    $backendSettings = array_merge($backendSettings, $dbSettings);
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

if ($currentAdmin instanceof Admins) {
    $menuItems = array_filter(
        $menuItems,
        static fn(array $item, string $id): bool => $canBackendRoute($id, 'index'),
        ARRAY_FILTER_USE_BOTH
    );
}

$canOpenSettings = $canBackendRoute('pages', 'settings');
$profileRoute = ['/pages/index'];
if ($currentAdmin instanceof Admins) {
    $selfProfileRoute = ['/admins/update', 'id' => (int)$currentAdmin->id];
    if ($canBackendRoute('admins', 'update', ['id' => (int)$currentAdmin->id])) {
        $profileRoute = $selfProfileRoute;
    } elseif ($canOpenSettings) {
        $profileRoute = ['/pages/settings'];
    }
}
$isAdminLoginRoute = Yii::$app->controller->route === 'pages/login';
$isLoginRoute = $isAdminLoginRoute;
$isMenuActive = static function (string $id, string $controllerId = '') : bool {
    $controller = Yii::$app->controller;
    if ($controller === null) {
        return false;
    }
    if ($id === 'pages') {
        return $controller->id === 'pages' && $controller->action !== null && $controller->action->id === 'index';
    }

    return $controller->id === $id || ($controllerId !== '' && $controller->id === $controllerId);
};
?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="<?= Yii::$app->language ?>" class="h-100">

<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <?php $this->registerCsrfMetaTags() ?>
    <meta name="theme-color" content="#2260ff">
    <title><?= Html::encode($this->title) ?></title>
    <?php $this->head() ?>

    <script>
        (function() {
            window.KiberOneSaveSettingsUrl = '<?= Yii::$app->urlManager->createUrl(['/pages/save-settings']) ?>';

            var dbSettings = <?= \yii\helpers\Json::htmlEncode($backendSettings) ?>;
            var themeKey = 'kiberone-admin-theme';

            // Sync database settings with localStorage
            if (dbSettings) {
                if (dbSettings.theme) localStorage.setItem(themeKey, dbSettings.theme);
                localStorage.setItem('kiberone-admin-sidebar-collapsed', dbSettings.sidebarCollapsed ? 'true' : 'false');
                localStorage.setItem('kiberone-admin-hide-logo', dbSettings.hideLogo ? 'true' : 'false');
                localStorage.setItem('kiberone-admin-hide-profile', dbSettings.hideProfile ? 'true' : 'false');
                localStorage.setItem('kiberone-admin-animations-disabled', dbSettings.enableAnimations ? 'false' : 'true');
                localStorage.setItem('kiberone-admin-table-density', dbSettings.tableDensity || 'default');
                localStorage.setItem('kiberone-admin-layout-container', dbSettings.layoutContainer || 'fluid');
            }

            var allowed = ['light', 'dark', 'darkPurple'];
            var stored = localStorage.getItem(themeKey);
            var theme = allowed.indexOf(stored) !== -1 ? stored : 'light';
            document.documentElement.setAttribute('data-theme', theme);

            // Apply all states to documentElement
            if (localStorage.getItem('kiberone-admin-sidebar-collapsed') === 'true') {
                document.documentElement.classList.add('sidebar-collapsed');
            } else {
                document.documentElement.classList.remove('sidebar-collapsed');
            }

            if (localStorage.getItem('kiberone-admin-hide-logo') === 'true') {
                document.documentElement.classList.add('hide-logo');
            } else {
                document.documentElement.classList.remove('hide-logo');
            }

            if (localStorage.getItem('kiberone-admin-hide-profile') === 'true') {
                document.documentElement.classList.add('hide-profile');
            } else {
                document.documentElement.classList.remove('hide-profile');
            }

            if (localStorage.getItem('kiberone-admin-animations-disabled') === 'true') {
                document.documentElement.classList.add('animations-disabled');
            } else {
                document.documentElement.classList.remove('animations-disabled');
            }

            if (localStorage.getItem('kiberone-admin-table-density') === 'compact') {
                document.documentElement.classList.add('table-density-compact');
            } else {
                document.documentElement.classList.remove('table-density-compact');
            }

            if (localStorage.getItem('kiberone-admin-layout-container') === 'fixed') {
                document.documentElement.classList.add('layout-fixed');
            } else {
                document.documentElement.classList.remove('layout-fixed');
            }
        })();

        document.addEventListener('DOMContentLoaded', () => {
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
        });
    </script>
</head>

<body id="body" class="<?= $isLoginRoute ? 'login' : '' ?><?= $isAdminLoginRoute ? ' login-admin' : '' ?>">
    <?php $this->beginBody() ?>
    <?= $this->render('_icon_sprite') ?>



    <div class="app-container">
        <header class="header">

            <nav class="nav w-100">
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
                                <img src="<?= $avatarUrl ?>" class="user-card__avatar-img" onerror="this.classList.add('is-hidden'); this.nextElementSibling.classList.remove('is-hidden');">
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

                        <?php foreach ($menuItems as $id => $item): ?>
                            <?php
                            $controllerId = strtolower(ltrim(preg_replace('/[A-Z]/', '-$0', $id), '-'));
                            $isActive = $isMenuActive($id, $controllerId);
                            ?>
                            <a href="<?= Yii::$app->urlManager->createUrl(['/' . $id]) ?>"
                                class="nav__link <?= $isActive ? 'active' : '' ?> <?= !empty($item['badge']) ? 'has-badge' : '' ?>">
                                <span class="menu-icon"><?= $item['icon'] ?></span>
                                <span class="menu-label"><?= Html::encode($item['label']) ?></span>
                                <?php if (!empty($item['badge'])): ?>
                                    <span class="menu-badge"><?= (int)$item['badge'] ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>

                        <a href="<?= Html::encode(rtrim(Yii::$app->params['frontendUrl'] ?? 'https://journal-kiber-one.ru', '/')) ?>/home" target="_blank" rel="noopener noreferrer" class="nav__link nav__link__white">
                            <span class="menu-icon"><svg>
                                    <use xlink:href="#icon-module"></use>
                                </svg></span>
                            <span class="menu-label">Дневник</span>
                        </a>

                        <?php if ($canOpenSettings): ?>
                            <button type="button" class="nav__link js-settings-toggle w-100 nav__link__white">
                                <span class="menu-icon"><svg>
                                        <use xlink:href="#icon-settings"></use>
                                    </svg></span>
                                <span class="menu-label">Настройки</span>
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <script>
                    (function() {
                        const navLinks = document.querySelector('.nav__links');
                        if (navLinks) {
                            const updateNavScrollShadows = () => {
                                const maxScroll = navLinks.scrollHeight - navLinks.clientHeight;
                                navLinks.classList.toggle('is-scrolled-top', navLinks.scrollTop > 4);
                                navLinks.classList.toggle('is-scrolled-bottom', navLinks.scrollTop < maxScroll - 4);
                            };
                            const savedScroll = localStorage.getItem('sidebarScroll');
                            if (savedScroll !== null) {
                                const scrollTopVal = parseInt(savedScroll, 10);
                                navLinks.scrollTop = scrollTopVal;
                                requestAnimationFrame(() => {
                                    navLinks.scrollTop = scrollTopVal;
                                    updateNavScrollShadows();
                                });
                            }
                            navLinks.addEventListener('scroll', function() {
                                localStorage.setItem('sidebarScroll', navLinks.scrollTop);
                                updateNavScrollShadows();
                            });
                            window.addEventListener('resize', updateNavScrollShadows);
                            updateNavScrollShadows();
                        }
                    })();
                </script>

                <?php if ($logoutRoute !== null): ?>
                    <?= Html::beginForm($logoutRoute, 'post', ['class' => 'sidebar-logout-form w-100']) ?>
                    <?= Html::submitButton(
                        '<span class="logout-btn-text">Выйти</span><span class="logout-btn-icon"><svg class="logout-btn-svg"><use xlink:href="#icon-logout"></use></svg></span>',
                        ['class' => 'btn btn__red btn__smal-14 w-100 logout-btn f faic fjcc g8']
                    ) ?>
                    <?= Html::endForm() ?>
                <?php endif; ?>
            </nav>


            <div class="moibile__menu">
                <div class="mobile__head w-100 f faic fjcsb g24" id="menuToggle">
                    <span id="btnText">Открыть меню</span>
                    <div class="mobile__btn">
                        <span></span>
                        <span></span>
                        <span></span>
                    </div>
                </div>

                <div class="mobile__body w-100 f fdc g6">
                    <?php if (!Yii::$app->user->isGuest): ?>

                        <?php foreach ($menuItems as $id => $item): ?>
                            <a href="<?= Yii::$app->urlManager->createUrl(['/' . $id]) ?>"
                                class="nav__link <?= $isMenuActive($id) ? 'active' : '' ?> <?= !empty($item['badge']) ? 'has-badge' : '' ?>">
                                <span class="menu-icon"><?= $item['icon'] ?></span>
                                <span class="menu-label"><?= Html::encode($item['label']) ?></span>
                                <?php if (!empty($item['badge'])): ?>
                                    <span class="menu-badge"><?= (int)$item['badge'] ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>

                        <a href="<?= Html::encode(rtrim(Yii::$app->params['frontendUrl'] ?? 'https://journal-kiber-one.ru', '/')) ?>/home" target="_blank" rel="noopener noreferrer" class="nav__link">
                            <span class="menu-icon"><svg>
                                    <use xlink:href="#icon-module"></use>
                                </svg></span>
                            <span class="menu-label">Дневник</span>
                        </a>

                        <?php if ($canOpenSettings): ?>
                            <button type="button" class="nav__link js-settings-toggle w-100 mobile-settings-toggle">
                                <span class="menu-icon"><svg>
                                        <use xlink:href="#icon-settings"></use>
                                    </svg></span>
                                <span class="menu-label">Настройки</span>
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($logoutRoute !== null): ?>
                        <?= Html::beginForm($logoutRoute, 'post', ['class' => 'w-100 mobile-logout-form']) ?>
                        <?= Html::submitButton(
                            '<span class="logout-btn-text">Выйти</span><span class="logout-btn-icon"><svg class="logout-btn-svg"><use xlink:href="#icon-logout"></use></svg></span>',
                            ['class' => 'btn btn__red btn__smal-14 w-100 logout-btn f faic fjcc g8']
                        ) ?>
                        <?= Html::endForm() ?>
                    <?php endif; ?>
                </div>

            </div>
        </header>

        <main role="main" class="main f">
            <?= $this->render('_flash_stack') ?>
            <div class="main-content-wrap f1 f">
                <?= $content ?>
            </div>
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
                    <div class="drawer-theme-picker">
                        <button type="button" class="drawer-theme-chip" data-theme-target="light">
                            Светлая
                        </button>
                        <button type="button" class="drawer-theme-chip" data-theme-target="dark">
                            Тёмная
                        </button>
                        <button type="button" class="drawer-theme-chip" data-theme-target="darkPurple">
                            Ягодная
                        </button>
                    </div>
                </div>


                <div class="settings-group">
                    <h4 class="settings-group-title">Боковое меню</h4>

                    <div class="settings-option">
                        <div class="settings-option-info">
                            <span class="settings-option-label">Свернуть меню</span>
                            <span class="settings-option-desc">Оставить видимыми только иконки разделов</span>
                        </div>
                        <label class="drawer-switch">
                            <input type="checkbox" id="settingCollapseSidebar">
                            <span class="drawer-slider"></span>
                        </label>
                    </div>

                    <div class="settings-option">
                        <div class="settings-option-info">
                            <span class="settings-option-label">Отображать логотип</span>
                            <span class="settings-option-desc">Показывать шапку KiberOne</span>
                        </div>
                        <label class="drawer-switch">
                            <input type="checkbox" id="settingShowLogo" checked>
                            <span class="drawer-slider"></span>
                        </label>
                    </div>

                    <div class="settings-option">
                        <div class="settings-option-info">
                            <span class="settings-option-label">Профиль администратора</span>
                            <span class="settings-option-desc">Отображать карточку в меню</span>
                        </div>
                        <label class="drawer-switch">
                            <input type="checkbox" id="settingShowProfile" checked>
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
                            <input type="checkbox" id="settingEnableAnimations" checked>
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

    <?php $this->endBody() ?>
</body>

</html>
<?php $this->endPage();
