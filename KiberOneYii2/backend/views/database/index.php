<?php

/** @var yii\web\View $this */
/** @var array $tables */
/** @var string $search */
/** @var array $database */

use backend\services\dashboard\AdminDashboardService;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'База данных — KiberOne Backend';
$num = static fn(mixed $value): string => number_format((int)$value, 0, ',', ' ');
?>
<div class="admin-dashboard dashboard-page database-page database-page--index">
    <section class="db-meta-strip">
        <div class="dashboard-card db-meta-card">
            <span class="db-meta-card__label">База данных</span>
            <strong class="db-meta-card__value"><?= Html::encode($database['name'] !== '' ? $database['name'] : '—') ?></strong>
        </div>
        <div class="dashboard-card db-meta-card">
            <span class="db-meta-card__label">Версия СУБД</span>
            <strong class="db-meta-card__value"><?= Html::encode($database['version'] !== '' ? $database['version'] : '—') ?></strong>
        </div>
        <div class="dashboard-card db-meta-card">
            <span class="db-meta-card__label">Размер БД</span>
            <strong class="db-meta-card__value"><?= Html::encode(AdminDashboardService::formatBytes($database['size_bytes'])) ?></strong>
        </div>
        <div class="dashboard-card db-meta-card">
            <span class="db-meta-card__label">Таблиц</span>
            <strong class="db-meta-card__value"><?= $num($database['tables_count']) ?></strong>
        </div>
    </section>

    <section class="dashboard-card">
        <div class="dashboard-card__head">
            <div class="dashboard-card__heading">
                <div>
                    <h2>Таблицы (<?= number_format((int)$pagerProvider->getTotalCount(), 0, ',', ' ') ?>)</h2>
                    <p>Нажмите на таблицу, чтобы открыть её записи</p>
                </div>
            </div>
            <div class="db-card-head__tools">
                <?= $this->render('@backend/views/layouts/_compact_pager', ['dataProvider' => $pagerProvider]) ?>
                <form method="get" action="<?= Html::encode(Url::to(['/database'])) ?>" class="f g6 f-g-1 search-container">
                    <input type="text" name="q" class="input f-g-1 index-search-input" value="<?= Html::encode($search) ?>" placeholder="Поиск по таблицам...">
                    <button type="submit" class="btn btn__secondary" title="Поиск" aria-label="Поиск">Найти</button>
                    <?php if ($search !== ''): ?>
                        <a class="btn btn__secondary db-btn-sm" href="<?= Html::encode(Url::to(['/database'])) ?>">Сброс</a>
                    <?php endif; ?>
                </form>
                <a class="btn btn__secondary db-btn-sm" href="<?= Html::encode(Url::to(['/migrations'])) ?>">Миграции</a>
            </div>
        </div>

        <?php if ($tables === []): ?>
            <p class="dashboard-empty-text">Таблицы не найдены.</p>
        <?php else: ?>
            <div class="db-grid-wrap">
                <div class="grid-view">
                    <table class="table">
                    <thead>
                        <tr>
                            <th>Таблица</th>
                            <th>Записей</th>
                            <th>Колонок</th>
                            <th>Размер</th>
                            <th>Первичный ключ</th>
                            <th>Комментарий</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tables as $table): ?>
                            <tr>
                                <td>
                                    <a class="db-table-link" href="<?= Html::encode(Url::to(['/database/rows', 'table' => $table['name']])) ?>">
                                        <?= Html::encode($table['name']) ?>
                                    </a>
                                </td>
                                <td class="db-num"><?= $table['rows'] === null ? '—' : $num($table['rows']) ?></td>
                                <td class="db-num"><?= (int)$table['columns_count'] ?></td>
                                <td class="db-num"><?= Html::encode(AdminDashboardService::formatBytes($table['size_bytes'])) ?></td>
                                <td>
                                    <?php if ($table['primary_key'] === []): ?>
                                        <span class="db-empty">нет</span>
                                    <?php else: ?>
                                        <span class="db-mono"><?= Html::encode(implode(', ', $table['primary_key'])) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $table['comment'] !== '' ? Html::encode($table['comment']) : '<span class="db-empty">—</span>' ?></td>
                                <td class="db-col-actions">
                                    <a class="btn btn__blue db-btn-sm" href="<?= Html::encode(Url::to(['/database/rows', 'table' => $table['name']])) ?>">Открыть</a>
                                    <a class="btn btn__blue db-btn-sm" href="<?= Html::encode(Url::to(['/database/structure', 'table' => $table['name']])) ?>">Структура</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </section>
</div>
