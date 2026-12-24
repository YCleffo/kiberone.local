<?php

/** @var yii\web\View $this */
/** @var array $dashboard */
/** @var bool $isAdmin */
/** @var \app\models\Admins|null $admin */

use backend\services\dashboard\AdminDashboardService;
use yii\helpers\Html;
use yii\helpers\Url;

$stats = $dashboard['stats'];
$resources = $dashboard['resources'];
$environment = $dashboard['environment'];
$database = $dashboard['database'];
$migrations = $dashboard['migrations'];
$schema = $dashboard['schema'];
$canManageDatabase = $admin !== null && $admin->isSuperAdmin();

$this->title = 'Обзор — KiberOne';

$num = static fn(mixed $value): string => number_format((int)$value, 0, ',', ' ');
$bytes = static fn(mixed $value, int $precision = 1): string => AdminDashboardService::formatBytes($value, $precision);
$duration = static fn(?int $seconds): string => AdminDashboardService::formatDuration($seconds);
$time = static function (?int $timestamp): string {
    return $timestamp ? date('d.m.Y H:i', (int)$timestamp) : '—';
};
$percentClass = static function (?float $percent): string {
    if ($percent === null) {
        return '';
    }
    if ($percent >= 90) {
        return 'is-danger';
    }
    if ($percent >= 75) {
        return 'is-warning';
    }

    return '';
};
$loadText = 'н/д';
if (is_array($resources['load'])) {
    $loadText = number_format((float)$resources['load'][0], 2, ',', ' ')
        . ' / ' . number_format((float)$resources['load'][1], 2, ',', ' ')
        . ' / ' . number_format((float)$resources['load'][2], 2, ',', ' ');
}
$cpuText = $resources['load_percent'] !== null
    ? number_format((float)$resources['load_percent'], 1, ',', ' ') . '%'
    : 'Нет данных';
$memoryText = $resources['memory_percent'] !== null
    ? number_format((float)$resources['memory_percent'], 1, ',', ' ') . '%'
    : 'Нет данных';
$diskText = $resources['disk_percent'] !== null
    ? number_format((float)$resources['disk_percent'], 1, ',', ' ') . '%'
    : 'Нет данных';

$statCards = [
    [
        'icon' => 'icon-students',
        'route' => '/users',
        'label' => 'Ученики',
        'value' => $stats['students_total'],
        'meta' => 'активных: ' . $num($stats['students_active']),
    ],
    [
        'icon' => 'icon-group',
        'route' => '/groups',
        'label' => 'Группы',
        'value' => $stats['groups_total'],
        'meta' => 'участников в группах: ' . $num($stats['memberships_active']),
    ],
    [
        'icon' => 'icon-parent',
        'route' => '/parents',
        'label' => 'Родители',
        'value' => $stats['parents_total'],
        'meta' => $stats['parents_pending'] > 0
            ? 'ожидают подтверждения: ' . $num($stats['parents_pending'])
            : 'подтверждённые и новые',
    ],
    [
        'icon' => 'icon-lk',
        'route' => '/admins',
        'label' => 'Сотрудники',
        'value' => $stats['staff_total'],
        'meta' => 'административные учётные записи',
    ],
    [
        'icon' => 'icon-module',
        'route' => '/modules',
        'label' => 'Модули',
        'value' => $stats['modules_total'],
        'meta' => 'учебных программ',
    ],
    [
        'icon' => 'icon-calendar',
        'route' => '/lessons',
        'label' => 'Занятия',
        'value' => $stats['lessons_total'],
        'meta' => 'запланировано: ' . $num($stats['lessons_scheduled']),
    ],
    [
        'icon' => 'icon-attendance',
        'route' => '/attendance',
        'label' => 'Посещаемость',
        'value' => $stats['attendance_total'],
        'meta' => 'отметок в журнале',
    ],
    [
        'icon' => 'icon-homework',
        'route' => '/homeworks',
        'label' => 'Домашние задания',
        'value' => $stats['homeworks_total'],
        'meta' => 'сдач: ' . $num($stats['homework_submissions_total']),
    ],
];

$extraStats = [
    ['label' => 'Участники в группах', 'value' => $num($stats['memberships_active'])],
    ['label' => 'Проведённые занятия', 'value' => $num($stats['lessons_completed'])],
    ['label' => 'Сдачи домашних заданий', 'value' => $num($stats['homework_submissions_total'])],
    ['label' => 'Результаты печати учеников', 'value' => $num($stats['student_typing_results_total'])],
    ['label' => 'Чаты', 'value' => $num($stats['chats_total'])],
    ['label' => 'Сообщения', 'value' => $num($stats['messages_total'])],
    ['label' => 'Приглашения родителей', 'value' => $num($stats['parent_invites_total'])],
    ['label' => 'Уведомления администраторов', 'value' => $num($stats['admin_notifications_total'])],
    ['label' => 'События аудита', 'value' => $num($stats['audit_events_total'])],
    ['label' => 'События безопасности', 'value' => $num($stats['security_events_total'])],
    ['label' => 'Ожидают подтверждения', 'value' => $num($stats['parents_pending'])],
];
?>
<div class="admin-dashboard dashboard-page">
    <?php if ($canManageDatabase && !empty($migrations['error'])): ?>
        <div class="dashboard-alert dashboard-alert--danger">
            <strong>Не удалось прочитать состояние миграций.</strong>
            <span><?= Html::encode($migrations['error']) ?></span>
        </div>
    <?php elseif ($canManageDatabase && $migrations['pending_count'] > 0): ?>
        <div class="dashboard-alert dashboard-alert--warning">
            <strong>Есть неприменённые миграции: <?= (int)$migrations['pending_count'] ?>.</strong>
            <span>Откройте раздел «Миграции» и примените их по порядку.</span>
        </div>
    <?php endif; ?>

    <?php if ($canManageDatabase && !$schema['ok']): ?>
        <div class="dashboard-alert dashboard-alert--danger">
            <strong>Проверка схемы БД нашла расхождения: <?= count($schema['errors']) ?>.</strong>
            <span>Проверьте миграции и структуру базы данных.</span>
        </div>
    <?php endif; ?>

    <section class="dashboard-stats-grid" aria-label="Основная статистика">
        <?php foreach ($statCards as $card): ?>
            <a class="stat-card" href="<?= Html::encode(Url::to([$card['route']])) ?>">
                <div class="stat-card__icon">
                    <svg>
                        <use xlink:href="#<?= Html::encode($card['icon']) ?>"></use>
                    </svg>
                </div>
                <div class="stat-card__content">
                    <div class="stat-card__value"><?= $num($card['value']) ?></div>
                    <div class="stat-card__label"><?= Html::encode($card['label']) ?></div>
                    <div class="stat-card__meta"><?= Html::encode($card['meta']) ?></div>
                </div>
            </a>
        <?php endforeach; ?>
    </section>

    <section class="dashboard-card">
        <div class="dashboard-card__head">
            <div class="dashboard-card__heading">
                <span class="dashboard-card__icon">
                    <svg>
                        <use xlink:href="#icon-notes"></use>
                    </svg>
                </span>
                <div>
                    <h2>Статистика</h2>
                    <p>Расширенные данные в кратком виде</p>
                </div>
            </div>
        </div>
        <div class="mini-stats-grid">
            <?php foreach ($extraStats as $item): ?>
                <div class="mini-stat">
                    <span class="mini-stat__label"><?= Html::encode($item['label']) ?></span>
                    <span class="mini-stat__value"><?= Html::encode($item['value']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ($isAdmin): ?>
        <section class="dashboard-panels">
            <article class="dashboard-card">
                <div class="dashboard-card__head">
                    <div class="dashboard-card__heading">
                        <span class="dashboard-card__icon">
                            <svg>
                                <use xlink:href="#icon-server"></use>
                            </svg>
                        </span>
                        <div>
                            <h2>Ресурсы сервера</h2>
                            <p>Нагрузка и окружение PHP</p>
                        </div>
                    </div>
                    <span class="status-pill <?= $schema['ok'] ? 'is-ok' : 'is-error' ?>">
                        <?= $schema['ok'] ? 'Схема в порядке' : 'Ошибок схемы: ' . count($schema['errors']) ?>
                    </span>
                </div>

                <div class="resource-meters">
                    <div class="resource-meter">
                        <div class="resource-meter__top">
                            <span class="resource-meter__label">Нагрузка процессора</span>
                            <span class="resource-meter__value"><?= Html::encode($cpuText) ?></span>
                        </div>
                        <?php if ($resources['load_percent'] !== null): ?>
                            <div class="meter-track">
                                <span class="meter-fill <?= Html::encode($percentClass($resources['load_percent'])) ?>"
                                    style="width: <?= Html::encode((string)min(100, max(0, (float)($resources['load_percent'] ?? 0)))) ?>%"></span>
                            </div>
                        <?php endif; ?>
                        <div class="resource-meter__hint">
                            <?php if ($resources['cpu_cores'] !== null): ?>
                                Ядер: <?= (int)$resources['cpu_cores'] ?>
                            <?php endif; ?>
                            <?php if (is_array($resources['load'])): ?>
                                · средняя нагрузка: <?= Html::encode($loadText) ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="resource-meter">
                        <div class="resource-meter__top">
                            <span class="resource-meter__label">Оперативная память</span>
                            <span class="resource-meter__value"><?= Html::encode($memoryText) ?></span>
                        </div>
                        <?php if ($resources['memory_percent'] !== null): ?>
                            <div class="meter-track">
                                <span class="meter-fill <?= Html::encode($percentClass($resources['memory_percent'])) ?>"
                                    style="width: <?= Html::encode((string)min(100, max(0, (float)($resources['memory_percent'] ?? 0)))) ?>%"></span>
                            </div>
                        <?php endif; ?>
                        <div class="resource-meter__hint">
                            <?php if ($resources['memory_total'] !== null): ?>
                                <?= Html::encode($bytes($resources['memory_used'])) ?> из <?= Html::encode($bytes($resources['memory_total'])) ?>
                            <?php else: ?>
                                системные данные недоступны
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="resource-meter">
                        <div class="resource-meter__top">
                            <span class="resource-meter__label">Диск</span>
                            <span class="resource-meter__value"><?= Html::encode($diskText) ?></span>
                        </div>
                        <?php if ($resources['disk_percent'] !== null): ?>
                            <div class="meter-track">
                                <span class="meter-fill <?= Html::encode($percentClass($resources['disk_percent'])) ?>"
                                    style="width: <?= Html::encode((string)min(100, max(0, (float)($resources['disk_percent'] ?? 0)))) ?>%"></span>
                            </div>
                        <?php endif; ?>
                        <div class="resource-meter__hint">
                            <?php if ($resources['disk_total'] !== null): ?>
                                <?= Html::encode($bytes($resources['disk_used'])) ?> из <?= Html::encode($bytes($resources['disk_total'])) ?>
                                · свободно <?= Html::encode($bytes($resources['disk_free'])) ?>
                            <?php else: ?>
                                данные о диске недоступны
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="dashboard-info-grid">
                    <div class="info-item">
                        <span class="info-item__label">Версия PHP</span>
                        <span class="info-item__value"><?= Html::encode($environment['php_version']) ?> · <?= Html::encode($environment['php_sapi']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-item__label">Операционная система</span>
                        <span class="info-item__value"><?= Html::encode($environment['os']) ?> · <?= Html::encode($environment['architecture']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-item__label">Веб-сервер</span>
                        <span class="info-item__value"><?= Html::encode($environment['server_software'] !== '' ? $environment['server_software'] : 'н/д') ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-item__label">Хост</span>
                        <span class="info-item__value"><?= Html::encode($environment['hostname']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-item__label">Часовой пояс и время</span>
                        <span class="info-item__value"><?= Html::encode($environment['timezone']) ?> · <?= Html::encode($environment['server_time']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-item__label">Аптайм сервера</span>
                        <span class="info-item__value"><?= Html::encode($duration($resources['uptime_seconds'])) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-item__label">Память PHP</span>
                        <span class="info-item__value">
                            <?= Html::encode($bytes($environment['php_memory_usage'], 0)) ?>
                            (пик <?= Html::encode($bytes($environment['php_memory_peak'], 0)) ?>)
                            · лимит <?= Html::encode($environment['memory_limit']) ?>
                        </span>
                    </div>
                    <div class="info-item">
                        <span class="info-item__label">Лимиты PHP</span>
                        <span class="info-item__value">
                            время: <?= (int)$environment['max_execution_time'] ?> с
                            · файл: <?= Html::encode($environment['upload_max_filesize']) ?>
                            · POST: <?= Html::encode($environment['post_max_size']) ?>
                        </span>
                    </div>
                </div>

                <div class="dashboard-extensions">
                    <span class="dashboard-extensions__label">Расширения PHP</span>
                    <div class="extension-list">
                        <?php foreach ($environment['extensions'] as $name => $loaded): ?>
                            <span class="extension-pill <?= $loaded ? 'is-ok' : 'is-missing' ?>">
                                <?= Html::encode((string)$name) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </article>

            <?php if ($canManageDatabase): ?>
                <article class="dashboard-card">
                    <div class="dashboard-card__head">
                        <div class="dashboard-card__heading">
                            <span class="dashboard-card__icon">
                                <svg>
                                    <use xlink:href="#icon-database"></use>
                                </svg>
                            </span>
                            <div>
                                <h2>База данных и миграции</h2>
                                <p>Версия, состояние схемы и последние изменения</p>
                            </div>
                        </div>
                        <span class="status-pill <?= $migrations['is_up_to_date'] ? 'is-ok' : 'is-warning' ?>">
                            <?= $migrations['is_up_to_date'] ? 'Актуально' : (!empty($migrations['error']) ? 'Недоступно' : ($migrations['orphaned_count'] > 0 ? 'Проверьте историю' : 'Ожидают: ' . (int)$migrations['pending_count'])) ?>
                        </span>
                    </div>

                    <div class="dashboard-info-grid">
                        <div class="info-item">
                            <span class="info-item__label">Версия базы данных</span>
                            <span class="info-item__value"><?= Html::encode($database['version'] !== '' ? $database['version'] : 'н/д') ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item__label">База данных</span>
                            <span class="info-item__value"><?= Html::encode($database['name'] !== '' ? $database['name'] : 'н/д') ?> · <?= Html::encode($database['charset'] !== '' ? $database['charset'] : '—') ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item__label">Размер БД</span>
                            <span class="info-item__value"><?= Html::encode($bytes($database['size_bytes'])) ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item__label">Таблиц в БД</span>
                            <span class="info-item__value"><?= $num($database['tables_count']) ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item__label">Миграции</span>
                            <span class="info-item__value">применено <?= (int)$migrations['applied_count'] ?> из <?= (int)$migrations['total'] ?></span>
                        </div>
                        <div class="info-item info-item--wide">
                            <span class="info-item__label">Последняя миграция</span>
                            <span class="info-item__value">
                                <?php if ($migrations['last_applied'] !== null): ?>
                                    <?= Html::encode($migrations['last_applied']['version']) ?>
                                <?php else: ?>
                                    ещё не применялись
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-item__label">Время последней миграции</span>
                            <span class="info-item__value">
                                <?= Html::encode($migrations['last_applied'] !== null ? $time($migrations['last_applied']['apply_time']) : '—') ?>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-item__label">Проверка схемы</span>
                            <span class="info-item__value"><?= $schema['ok'] ? 'ошибок нет' : 'ошибок: ' . count($schema['errors']) ?></span>
                        </div>
                    </div>

                    <?php if (!$schema['ok']): ?>
                        <details class="dashboard-schema-errors">
                            <summary>Показать ошибки проверки схемы</summary>
                            <ul>
                                <?php foreach ($schema['errors'] as $error): ?>
                                    <li><?= Html::encode($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>

                    <div class="dashboard-card__section">
                        <h3 class="dashboard-card__section-title">Последние применённые миграции</h3>
                        <?php if ($migrations['recent_applied'] === []): ?>
                            <p class="dashboard-empty-text">Миграции ещё не применялись.</p>
                        <?php else: ?>
                            <div class="dashboard-migration-list">
                                <?php foreach ($migrations['recent_applied'] as $migration): ?>
                                    <div class="dashboard-migration-item">
                                        <div class="dashboard-migration-item__main">
                                            <span class="dashboard-migration-item__name"><?= Html::encode($migration['version']) ?></span>
                                            <span class="dashboard-migration-item__desc"><?= Html::encode($migration['name']) ?></span>
                                        </div>
                                        <span class="dashboard-migration-item__time"><?= Html::encode($time($migration['apply_time'])) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($migrations['pending_count'] > 0): ?>
                        <div class="dashboard-pending-box">
                            <div>
                                <strong>Ожидают применения: <?= (int)$migrations['pending_count'] ?></strong>
                                <span>Ближайшая: <?= Html::encode($migrations['pending'][0]['version'] ?? '') ?></span>
                            </div>
                            <form method="post" action="<?= Html::encode(Url::to(['/migrations/apply'])) ?>" class="dashboard-inline-form js-confirm-submit"
                                data-confirm="Применить неприменённые миграции по порядку?">
                                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                                <button type="submit" class="btn btn__blue">Применить</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <div class="dashboard-card__footer">
                        <a href="<?= Html::encode(Url::to(['/migrations'])) ?>" class="btn btn__blue">Открыть управление миграциями</a>
                    </div>
                </article>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>