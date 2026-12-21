<?php

/** @var yii\web\View $this */
/** @var string $table */
/** @var array $columns */
/** @var array $pk */
/** @var array $rows */
/** @var int $total */
/** @var int $page */
/** @var int $pageSize */
/** @var int $totalPages */
/** @var string $search */
/** @var string $searchColumn */
/** @var string $sort */
/** @var string $dir */
/** @var array $searchableColumns */

use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Таблица ' . $table . ' — База данных';
$num = static fn(mixed $value): string => number_format((int)$value, 0, ',', ' ');

$persistParams = array_filter([
    'table' => $table,
    'q' => $search,
    'column' => $searchColumn,
    'pageSize' => $pageSize,
    'sort' => $sort,
    'dir' => $dir,
], static fn(mixed $value): bool => $value !== '' && $value !== null);

$pageUrl = static fn(int $pageNumber): string => Url::to(array_merge(
    ['/database/rows'],
    $persistParams,
    ['page' => $pageNumber]
));
$sortUrl = static function (string $column) use ($persistParams, $sort, $dir): string {
    $params = $persistParams;
    $params['sort'] = $column;
    $params['dir'] = ($sort === $column && $dir === 'asc') ? 'desc' : 'asc';
    $params['page'] = 1;

    return Url::to(array_merge(['/database/rows'], $params));
};
$exportUrl = Url::to(array_merge(
    ['/database/export'],
    array_filter([
        'table' => $table,
        'q' => $search,
        'column' => $searchColumn,
        'sort' => $sort,
        'dir' => $dir,
    ], static fn(mixed $value): bool => $value !== '' && $value !== null)
));

$hasPk = $pk !== [];
$firstColumn = $columns[0]['name'] ?? '';
$from = $total > 0 ? (($page - 1) * $pageSize) + 1 : 0;
$to = min($total, $page * $pageSize);
$pageSizes = [10, 20, 50, 100, 200, 500];
if (!in_array($pageSize, $pageSizes, true)) {
    $pageSizes[] = $pageSize;
    sort($pageSizes);
}
?>
<div class="admin-dashboard dashboard-page database-page database-page--rows">
    <div class="db-page-bar">
        <a class="db-back-link" href="<?= Html::encode(Url::to(['/database'])) ?>">← Все таблицы</a>
        <div class="dashboard-header__actions">
            <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/database/rows', 'table' => $table])) ?>">Обновить</a>
            <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/database/structure', 'table' => $table])) ?>">Структура</a>
            <a class="btn btn__blue" href="<?= Html::encode($exportUrl) ?>" target="_blank" rel="noopener">Экспорт CSV</a>
            <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/database/create', 'table' => $table])) ?>">Добавить запись</a>
        </div>
    </div>

    <?php if (!$hasPk): ?>
        <div class="dashboard-alert dashboard-alert--warning">
            <strong>В таблице нет первичного ключа.</strong>
            <span>Доступны просмотр, поиск, добавление и экспорт; быстрое редактирование и удаление записей отключены.</span>
        </div>
    <?php endif; ?>

    <div class="db-toolbar">
        <form method="get" action="<?= Html::encode(Url::to(['/database/rows'])) ?>" class="db-filter-form">
            <input type="hidden" name="table" value="<?= Html::encode($table) ?>">
            <?php if ($sort !== ''): ?>
                <input type="hidden" name="sort" value="<?= Html::encode($sort) ?>">
                <input type="hidden" name="dir" value="<?= Html::encode($dir) ?>">
            <?php endif; ?>
            <input type="text" name="q" class="db-search-input" value="<?= Html::encode($search) ?>" placeholder="Поиск по таблице...">
            <select name="column" class="db-select" aria-label="Колонка для поиска">
                <option value="">Все колонки</option>
                <?php foreach ($searchableColumns as $column): ?>
                    <option value="<?= Html::encode((string)$column['name']) ?>" <?= $searchColumn === $column['name'] ? 'selected' : '' ?>>
                        <?= Html::encode((string)$column['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="pageSize" class="db-select" aria-label="Записей на страницу" onchange="this.form.submit()">
                <?php foreach ($pageSizes as $size): ?>
                    <option value="<?= (int)$size ?>" <?= $pageSize === (int)$size ? 'selected' : '' ?>><?= (int)$size ?> на странице</option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn__blue db-btn-sm">Найти</button>
            <?php if ($search !== '' || $searchColumn !== ''): ?>
                <a class="btn btn__blue db-btn-sm" href="<?= Html::encode(Url::to(['/database/rows', 'table' => $table])) ?>">Сбросить</a>
            <?php endif; ?>
        </form>

        <?php if ($hasPk && $rows !== []): ?>
            <form id="db-bulk-delete-form" method="post" action="<?= Html::encode(Url::to(['/database/delete-multiple', 'table' => $table])) ?>" class="db-bulk-form js-confirm-submit" data-confirm="Удалить выбранные записи? Действие необратимо.">
                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                <button type="submit" class="btn btn__red db-btn-sm">Удалить выбранные</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($rows === []): ?>
        <section class="dashboard-card">
            <p class="dashboard-empty-text">
                <?= $search !== '' ? 'По запросу ничего не найдено.' : 'В таблице пока нет записей.' ?>
            </p>
        </section>
    <?php else: ?>
        <div class="db-grid-wrap">
            <table class="db-grid">
                <thead>
                    <tr>
                        <?php if ($hasPk): ?>
                            <th class="db-col-check">
                                <input type="checkbox" id="db-check-all" aria-label="Выбрать все записи">
                            </th>
                        <?php endif; ?>
                        <?php foreach ($columns as $column): ?>
                            <th title="<?= Html::encode((string)$column['dbType']) ?>">
                                <a class="db-sort-link <?= $sort === $column['name'] ? 'is-active' : '' ?>" href="<?= Html::encode($sortUrl((string)$column['name'])) ?>">
                                    <?= Html::encode((string)$column['name']) ?>
                                    <?php if ($sort === $column['name']): ?>
                                        <span class="db-sort-arrow"><?= $dir === 'asc' ? '▲' : '▼' ?></span>
                                    <?php endif; ?>
                                </a>
                            </th>
                        <?php endforeach; ?>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $rowIndex => $row): ?>
                        <tr>
                            <?php if ($hasPk): ?>
                                <td class="db-col-check">
                                    <input type="checkbox" class="db-row-check" name="selection[]" value="<?= Html::encode((string)$row['token']) ?>" form="db-bulk-delete-form" aria-label="Выбрать запись">
                                </td>
                            <?php endif; ?>
                            <?php foreach ($columns as $column): ?>
                                <?php
                                $columnName = (string)$column['name'];
                                $cell = $row['cells'][$columnName];
                                $display = $cell['display'];
                                $rawString = $cell['raw'] === null ? '' : (string)$cell['raw'];
                                $title = mb_strlen($rawString, 'UTF-8') > 80 ? mb_substr($rawString, 0, 1000, 'UTF-8') : '';
                                ?>
                                <td class="<?= $display['is_null'] ? 'db-cell-null' : '' ?>">
                                    <?php if ($display['is_null']): ?>
                                        <span class="db-null">NULL</span>
                                    <?php elseif (!empty($display['empty'])): ?>
                                        <span class="db-empty">—</span>
                                    <?php elseif ($hasPk && $columnName === $firstColumn): ?>
                                        <a class="db-cell-link db-cell-text" href="<?= Html::encode(Url::to(['/database/view', 'table' => $table, 'id' => $row['token']])) ?>" title="<?= Html::encode($title) ?>">
                                            <?= Html::encode($display['text']) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="db-cell-text" title="<?= Html::encode($title) ?>"><?= Html::encode($display['text']) ?></span>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <td class="db-col-actions">
                                <?php if ($hasPk && $row['token'] !== ''): ?>
                                    <a class="btn btn__blue db-btn-sm" href="<?= Html::encode(Url::to(['/database/view', 'table' => $table, 'id' => $row['token']])) ?>">Открыть</a>
                                    <a class="btn btn__blue db-btn-sm" href="<?= Html::encode(Url::to(['/database/update', 'table' => $table, 'id' => $row['token']])) ?>">Изменить</a>
                                    <form method="post" action="<?= Html::encode(Url::to(['/database/delete', 'table' => $table, 'id' => $row['token']])) ?>" class="db-inline-form js-confirm-submit" data-confirm="Удалить запись из таблицы <?= Html::encode($table) ?>?">
                                        <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                                        <button type="submit" class="btn btn__red db-btn-sm">Удалить</button>
                                    </form>
                                <?php else: ?>
                                    <span class="db-empty">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="db-pagination">
            <span class="db-pagination__info">Показано <?= $num($from) ?>–<?= $num($to) ?> из <?= $num($total) ?></span>
            <div class="db-pagination__links">
                <?php if ($page > 1): ?>
                    <a class="btn btn__blue db-btn-sm" href="<?= Html::encode($pageUrl($page - 1)) ?>">← Назад</a>
                <?php endif; ?>
                <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                    <?php if ($p === $page): ?>
                        <span class="db-page-current"><?= (int)$p ?></span>
                    <?php else: ?>
                        <a class="db-page-link" href="<?= Html::encode($pageUrl($p)) ?>"><?= (int)$p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn__blue db-btn-sm" href="<?= Html::encode($pageUrl($page + 1)) ?>">Вперёд →</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php
$this->registerJs(<<<'JS'
(function () {
    var checkAll = document.getElementById('db-check-all');
    if (!checkAll) return;
    checkAll.addEventListener('change', function () {
        document.querySelectorAll('.db-row-check').forEach(function (checkbox) {
            checkbox.checked = checkAll.checked;
        });
    });
})();
JS);
