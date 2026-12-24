<?php

/** @var yii\web\View $this */
/** @var array $items */
/** @var array $summary */
/** @var array $schema */
/** @var array|null $report */
/** @var string $search */
/** @var string $statusFilter */

use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Миграции — KiberOne Backend';

$formatVersionDate = static function (string $version): string {
    if (preg_match('/^m(\d{2})(\d{2})(\d{2})_(\d{2})(\d{2})(\d{2})/', $version, $m)) {
        return sprintf('20%s-%s-%s %s:%s:%s', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6]);
    }

    return '';
};
$formatTimestamp = static function (?int $timestamp): string {
    return $timestamp ? date('d.m.Y H:i:s', (int)$timestamp) : '—';
};
$reportIsSuccess = is_array($report) && !empty($report['success']);
$reportApplied = is_array($report) ? ($report['applied'] ?? []) : [];
$reportFailed = is_array($report) ? ($report['failed'] ?? null) : null;
$reportIsRollback = is_array($report) && ($report['action'] ?? '') === 'rollback';
?>
<div class="admin-dashboard migrations-page">
    <div class="dashboard-actions-bar">
        <form method="get" action="<?= Html::encode(Url::to(['/migrations'])) ?>" class="db-inline-search">
            <input type="text" name="search" class="index-search-input" value="<?= Html::encode($search ?? '') ?>" placeholder="Поиск по версии или описанию...">
            <select name="status" class="db-select" aria-label="Статус миграций">
                <option value="" <?= ($statusFilter ?? '') === '' ? 'selected' : '' ?>>Все статусы</option>
                <option value="applied" <?= ($statusFilter ?? '') === 'applied' ? 'selected' : '' ?>>Применённые</option>
                <option value="pending" <?= ($statusFilter ?? '') === 'pending' ? 'selected' : '' ?>>Ожидают</option>
            </select>
            <button type="submit" class="btn btn__secondary" title="Поиск" aria-label="Поиск">Найти</button>
            <?php if (($search ?? '') !== '' || ($statusFilter ?? '') !== ''): ?>
                <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/migrations'])) ?>">Сброс</a>
            <?php endif; ?>
        </form>
        <a href="<?= Html::encode(Url::to(['/migrations'])) ?>" class="btn btn__blue">Обновить</a>
        <?php if ($summary['pending_count'] > 0): ?>
            <form method="post" action="<?= Html::encode(Url::to(['/migrations/apply'])) ?>" class="dashboard-inline-form js-confirm-submit"
                data-confirm="Применить миграции по порядку? Миграции могут изменять структуру и данные БД.">
                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                <button type="submit" class="btn btn__blue">
                    Применить миграции (<?= (int)$summary['pending_count'] ?>)
                </button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!empty($summary['error'])): ?>
        <div class="dashboard-alert dashboard-alert--danger">
            <strong>Не удалось прочитать состояние миграций.</strong>
            <span><?= Html::encode($summary['error']) ?></span>
        </div>
    <?php endif; ?>

    <?php if (is_array($report)): ?>
        <div class="dashboard-alert <?= $reportIsSuccess ? 'dashboard-alert--success' : 'dashboard-alert--danger' ?>">
            <strong><?= Html::encode((string)($report['message'] ?? ($reportIsSuccess ? 'Готово.' : 'Ошибка.'))) ?></strong>
            <?php if (!empty($report['error']) && $reportFailed === null): ?>
                <span><?= Html::encode((string)$report['error']) ?></span>
            <?php endif; ?>
        </div>

        <?php if ($reportApplied !== []): ?>
            <section class="dashboard-card migration-report">
                <div class="dashboard-card__head">
                    <div class="dashboard-card__heading">
                        <span class="dashboard-card__icon">
                            <svg><use xlink:href="#icon-migrations"></use></svg>
                        </span>
                        <div>
                            <h2>Журнал выполнения</h2>
                            <p>Результат последнего запуска миграций</p>
                        </div>
                    </div>
                </div>
                <div class="migration-report__list">
                    <?php foreach ($reportApplied as $applied): ?>
                        <div class="migration-report__item">
                            <div class="migration-report__head">
                                <span class="status-pill is-ok"><?= !empty($applied['success']) ? ($reportIsRollback ? 'Откатена' : 'Применена') : 'Ошибка' ?></span>
                                <span class="migration-report__name"><?= Html::encode((string)($applied['version'] ?? '')) ?></span>
                                <span class="migration-report__duration"><?= Html::encode((string)($applied['duration'] ?? '0')) ?> с</span>
                            </div>
                            <?php if (!empty($applied['output'])): ?>
                                <pre class="migration-log"><?= Html::encode((string)$applied['output']) ?></pre>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if (is_array($reportFailed)): ?>
            <section class="dashboard-card migration-report migration-report--failed">
                <div class="dashboard-card__head">
                    <div class="dashboard-card__heading">
                        <span class="dashboard-card__icon">
                            <svg><use xlink:href="#icon-migrations"></use></svg>
                        </span>
                        <div>
                            <h2><?= $reportIsRollback ? 'Откат не выполнен' : 'Миграция остановлена' ?></h2>
                            <p><?= Html::encode((string)($reportFailed['version'] ?? '')) ?></p>
                        </div>
                    </div>
                </div>
                <p class="migration-error-text"><?= Html::encode((string)($reportFailed['error'] ?? 'Неизвестная ошибка')) ?></p>
                <?php if (!empty($reportFailed['output'])): ?>
                    <pre class="migration-log"><?= Html::encode((string)$reportFailed['output']) ?></pre>
                <?php endif; ?>
                <p class="migration-hint">
                    <?= $reportIsRollback
                        ? 'Запись в истории сохраняется, пока откат не завершится успешно.'
                        : 'Исправьте ошибку и запустите применение ещё раз. Уже применённые до сбоя миграции повторно не выполняются.' ?>
                </p>
            </section>
        <?php endif; ?>
    <?php endif; ?>

    <section class="migration-summary-grid">
        <div class="migration-summary-card">
            <span class="migration-summary-card__label">Всего миграций</span>
            <span class="migration-summary-card__value"><?= empty($summary['error']) ? (int)$summary['total'] : '—' ?></span>
        </div>
        <div class="migration-summary-card">
            <span class="migration-summary-card__label">Применено</span>
            <span class="migration-summary-card__value is-ok"><?= empty($summary['error']) ? (int)$summary['applied_count'] : '—' ?></span>
        </div>
        <div class="migration-summary-card">
            <span class="migration-summary-card__label">Ожидают</span>
            <span class="migration-summary-card__value <?= $summary['pending_count'] > 0 ? 'is-warning' : '' ?>"><?= empty($summary['error']) ? (int)$summary['pending_count'] : '—' ?></span>
        </div>
        <div class="migration-summary-card">
            <span class="migration-summary-card__label">Проверка схемы</span>
            <span class="migration-summary-card__value <?= $schema['ok'] ? 'is-ok' : 'is-error' ?>">
                <?= $schema['ok'] ? 'OK' : count($schema['errors']) ?>
            </span>
        </div>
    </section>

    <?php if (!$schema['ok']): ?>
        <div class="dashboard-alert dashboard-alert--danger">
            <strong>Схема БД отличается от ожидаемой (<?= count($schema['errors']) ?: 0 ?>):</strong>
            <ul class="migration-schema-errors">
                <?php foreach ($schema['errors'] as $error): ?>
                    <li><?= Html::encode($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($summary['orphaned_count'] > 0): ?>
        <div class="dashboard-alert dashboard-alert--warning">
            <strong>В таблице migration есть записи без файлов миграций: <?= (int)$summary['orphaned_count'] ?>.</strong>
            <span><?= Html::encode(implode(', ', array_column($summary['orphaned'], 'version'))) ?></span>
        </div>
    <?php endif; ?>

    <section class="dashboard-card migration-list-card">
        <div class="dashboard-card__head">
            <div class="dashboard-card__heading">
                <span class="dashboard-card__icon">
                    <svg><use xlink:href="#icon-migrations"></use></svg>
                </span>
                <div>
                    <h2>Список миграций</h2>
                    <p>Порядок применения и время выполнения</p>
                </div>
            </div>
            <?php if ($summary['applied_count'] > 0): ?>
                <form method="post" action="<?= Html::encode(Url::to(['/migrations/rollback'])) ?>" class="dashboard-inline-form js-confirm-submit"
                    data-confirm="Откатить последнюю применённую миграцию? Откат может удалить таблицы, колонки и содержащиеся в них данные.">
                    <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                    <button type="submit" class="btn btn__red">Откатить последнюю</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (!empty($summary['error'])): ?>
            <p class="dashboard-empty-text">Список миграций временно недоступен.</p>
        <?php elseif ($items === []): ?>
            <?php if (($search ?? '') !== '' || ($statusFilter ?? '') !== ''): ?>
                <p class="dashboard-empty-text">По текущим фильтрам ничего не найдено. Измените условие поиска или статус и нажмите «Найти», либо сбросьте фильтры.</p>
            <?php else: ?>
                <p class="dashboard-empty-text">Файлы миграций не найдены в каталоге console/migrations.</p>
            <?php endif; ?>
        <?php else: ?>
            <div class="migration-list">
                <?php foreach ($items as $item): ?>
                    <?php
                    $applied = !empty($item['applied']);
                    $versionDate = $formatVersionDate((string)$item['version']);
                    ?>
                    <article class="migration-row <?= $applied ? 'is-applied' : 'is-pending' ?>">
                        <div class="migration-row__status">
                            <span class="status-pill <?= $applied ? 'is-ok' : 'is-warning' ?>">
                                <?= $applied ? 'Применена' : 'Ожидает' ?>
                            </span>
                        </div>
                        <div class="migration-row__main">
                            <div class="migration-row__version"><?= Html::encode((string)$item['version']) ?></div>
                            <?php if (!empty($item['description'])): ?>
                                <div class="migration-row__description"><?= Html::encode((string)$item['description']) ?></div>
                            <?php endif; ?>
                            <div class="migration-row__meta">
                                <?php if ($versionDate !== ''): ?>
                                    <span>метка: <?= Html::encode($versionDate) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($item['risky'])): ?>
                                    <span class="risk-chip">меняет структуру/данные</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="migration-row__time">
                            <?php if ($applied): ?>
                                <span class="migration-row__time-label">Применена</span>
                                <span><?= Html::encode($formatTimestamp(isset($item['apply_time']) ? (int)$item['apply_time'] : null)) ?></span>
                            <?php else: ?>
                                <span class="migration-row__time-label">Статус</span>
                                <span>ещё не применялась</span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
