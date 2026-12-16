<?php

/** @var yii\web\View $this */
/** @var string $table */
/** @var string $token */
/** @var array $row */
/** @var array $columns */
/** @var array $displayValues */

use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Запись в ' . $table . ' — База данных';
$hasPk = $columns !== [] && array_filter($columns, static fn(array $column): bool => !empty($column['primaryKey'])) !== [];
?>
<div class="admin-dashboard dashboard-page database-page">
    <div class="db-page-bar">
        <a class="db-back-link" href="<?= Html::encode(Url::to(['/database/rows', 'table' => $table])) ?>">← К таблице «<?= Html::encode($table) ?>»</a>
        <div class="dashboard-header__actions">
            <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/database/rows', 'table' => $table])) ?>">К списку</a>
            <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/database/structure', 'table' => $table])) ?>">Структура</a>
            <?php if ($hasPk): ?>
                <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/database/update', 'table' => $table, 'id' => $token])) ?>">Редактировать</a>
                <form method="post" action="<?= Html::encode(Url::to(['/database/delete', 'table' => $table, 'id' => $token])) ?>" class="db-inline-form js-confirm-submit" data-confirm="Удалить запись из таблицы <?= Html::encode($table) ?>?">
                    <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                    <button type="submit" class="btn btn__red">Удалить</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <section class="dashboard-card">
        <div class="db-view-grid">
            <?php foreach ($displayValues as $columnName => $item): ?>
                <?php
                $column = $item['column'];
                $value = $item['value'];
                $valueString = $value === null ? '' : (string)$value;
                $isWide = mb_strlen($valueString, 'UTF-8') > 80
                    || str_contains($valueString, "\n")
                    || in_array($column['category'], ['json'], true)
                    || in_array($column['baseType'], ['text', 'mediumtext', 'longtext'], true);
                ?>
                <div class="db-view-item <?= $isWide ? 'db-view-item--wide' : '' ?>">
                    <div class="db-view-item__label">
                        <span><?= Html::encode((string)$columnName) ?></span>
                        <span class="db-field__type"><?= Html::encode((string)$column['dbType']) ?><?= !empty($column['primaryKey']) ? ' · PK' : '' ?><?= !empty($column['generated']) ? ' · GENERATED' : '' ?></span>
                    </div>
                    <?php if ($value === null): ?>
                        <span class="db-null">NULL</span>
                    <?php elseif ($valueString === ''): ?>
                        <span class="db-empty">пустая строка</span>
                    <?php else: ?>
                        <pre class="db-view-value"><?= Html::encode($valueString) ?></pre>
                    <?php endif; ?>
                    <?php if ((string)$column['comment'] !== ''): ?>
                        <div class="db-field__hint"><?= Html::encode((string)$column['comment']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>
