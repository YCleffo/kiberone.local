<?php

/** @var yii\web\View $this */
/** @var string $table */
/** @var array $columns */
/** @var array $indexes */
/** @var array $foreignKeys */

use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Структура ' . $table . ' — База данных';
?>
<div class="admin-dashboard dashboard-page database-page">
    <div class="db-page-bar">
        <a class="db-back-link" href="<?= Html::encode(Url::to(['/database/rows', 'table' => $table])) ?>">← К таблице «<?= Html::encode($table) ?>»</a>
        <div class="dashboard-header__actions">
            <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/database/rows', 'table' => $table])) ?>">Открыть записи</a>
            <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/database/export', 'table' => $table])) ?>" target="_blank" rel="noopener">Экспорт CSV</a>
        </div>
    </div>

    <section class="dashboard-card">
        <div class="dashboard-card__head">
            <div class="dashboard-card__heading">
                <span class="dashboard-card__icon"><svg><use xlink:href="#icon-database"></use></svg></span>
                <div>
                    <h2>Колонки (<?= count($columns) ?>)</h2>
                    <p>Типы, значения по умолчанию и признаки</p>
                </div>
            </div>
        </div>
        <div class="db-grid-wrap">
            <table class="db-grid">
                <thead>
                    <tr>
                        <th>Колонка</th>
                        <th>Тип</th>
                        <th>NULL</th>
                        <th>Ключ</th>
                        <th>По умолчанию</th>
                        <th>Extra</th>
                        <th>Комментарий</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($columns as $column): ?>
                        <tr>
                            <td><span class="db-mono"><?= Html::encode((string)$column['name']) ?></span></td>
                            <td><span class="db-mono"><?= Html::encode((string)$column['dbType']) ?></span></td>
                            <td><?= $column['allowNull'] ? 'да' : 'нет' ?></td>
                            <td><?= !empty($column['primaryKey']) ? 'PRIMARY' : '<span class="db-empty">—</span>' ?></td>
                            <td><?= $column['default'] === null ? '<span class="db-null">NULL</span>' : Html::encode((string)$column['default']) ?></td>
                            <td><?= $column['extra'] !== '' ? Html::encode((string)$column['extra']) : '<span class="db-empty">—</span>' ?></td>
                            <td><?= $column['comment'] !== '' ? Html::encode((string)$column['comment']) : '<span class="db-empty">—</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="dashboard-card">
        <div class="dashboard-card__head">
            <div class="dashboard-card__heading">
                <span class="dashboard-card__icon"><svg><use xlink:href="#icon-database"></use></svg></span>
                <div>
                    <h2>Индексы (<?= count($indexes) ?>)</h2>
                    <p>Ключи и составные индексы</p>
                </div>
            </div>
        </div>
        <?php if ($indexes === []): ?>
            <p class="dashboard-empty-text">Индексы не найдены.</p>
        <?php else: ?>
            <div class="db-grid-wrap">
                <table class="db-grid">
                    <thead>
                        <tr>
                            <th>Имя</th>
                            <th>Тип</th>
                            <th>Колонки</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($indexes as $index): ?>
                            <tr>
                                <td><span class="db-mono"><?= Html::encode((string)$index['name']) ?></span></td>
                                <td><?= !empty($index['primary']) ? 'PRIMARY' : (!empty($index['unique']) ? 'UNIQUE' : 'INDEX') ?></td>
                                <td><span class="db-mono"><?= Html::encode(implode(', ', $index['columns'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="dashboard-card">
        <div class="dashboard-card__head">
            <div class="dashboard-card__heading">
                <span class="dashboard-card__icon"><svg><use xlink:href="#icon-database"></use></svg></span>
                <div>
                    <h2>Внешние ключи (<?= count($foreignKeys) ?>)</h2>
                    <p>Связи с другими таблицами</p>
                </div>
            </div>
        </div>
        <?php if ($foreignKeys === []): ?>
            <p class="dashboard-empty-text">Внешние ключи отсутствуют.</p>
        <?php else: ?>
            <div class="db-grid-wrap">
                <table class="db-grid">
                    <thead>
                        <tr>
                            <th>Колонка</th>
                            <th>Ссылается на</th>
                            <th>Ограничение</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($foreignKeys as $fk): ?>
                            <tr>
                                <td><span class="db-mono"><?= Html::encode((string)$fk['column']) ?></span></td>
                                <td>
                                    <a class="db-table-link" href="<?= Html::encode(Url::to(['/database/rows', 'table' => $fk['table']])) ?>">
                                        <?= Html::encode((string)$fk['table'] . '.' . (string)$fk['ref_column']) ?>
                                    </a>
                                </td>
                                <td><span class="db-mono"><?= Html::encode((string)$fk['constraint']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
