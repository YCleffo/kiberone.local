<?php

/** @var yii\web\View $this */
/** @var string $table */
/** @var array $columns */
/** @var array $values */
/** @var array $errors */
/** @var array $fkMap */
/** @var array $fkOptions */
/** @var string $mode */
/** @var string|null $rowToken */
/** @var array|null $originalRow */

use yii\helpers\Html;
use yii\helpers\Url;

$isUpdate = $mode === 'update';
$this->title = ($isUpdate ? 'Изменить запись' : 'Добавить запись') . ' — ' . $table;
$actionUrl = $isUpdate
    ? Url::to(['/database/update', 'table' => $table, 'id' => $rowToken])
    : Url::to(['/database/create', 'table' => $table]);
$generatedColumns = [];
foreach ($columns as $column) {
    if (!empty($column['generated'])) {
        $generatedColumns[] = (string)$column['name'];
    }
}
?>
<div class="admin-dashboard dashboard-page database-page">
    <div class="db-page-bar">
        <?php if ($isUpdate): ?>
            <a class="db-back-link" href="<?= Html::encode(Url::to(['/database/view', 'table' => $table, 'id' => $rowToken])) ?>">← К записи</a>
        <?php else: ?>
            <a class="db-back-link" href="<?= Html::encode(Url::to(['/database/rows', 'table' => $table])) ?>">← К таблице «<?= Html::encode($table) ?>»</a>
        <?php endif; ?>
        <div class="dashboard-header__actions">
            <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/database/structure', 'table' => $table])) ?>">Структура</a>
            <?php if ($isUpdate && $rowToken): ?>
                <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/database/view', 'table' => $table, 'id' => $rowToken])) ?>">Отмена</a>
            <?php else: ?>
                <a class="btn btn__blue" href="<?= Html::encode(Url::to(['/database/rows', 'table' => $table])) ?>">Отмена</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($errors !== []): ?>
        <div class="dashboard-alert dashboard-alert--danger">
            <strong>Не удалось сохранить запись:</strong>
            <ul class="db-error-list">
                <?php foreach ($errors as $error): ?>
                    <li><?= Html::encode((string)$error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <section class="dashboard-card db-form-card">
        <form method="post" action="<?= Html::encode($actionUrl) ?>" class="db-form" autocomplete="off">
            <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>

            <div class="db-form-grid">
                <?php foreach ($columns as $column): ?>
                    <?php
                    $name = (string)$column['name'];
                    if (!empty($column['generated'])) {
                        continue;
                    }
                    if (!empty($column['autoIncrement']) && !$isUpdate) {
                        continue;
                    }
                    $fieldId = 'db-field-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $name);
                    $error = isset($errors[$name]) ? (string)$errors[$name] : '';
                    $value = $values[$name] ?? '';
                    $valueString = $value === null ? '' : (string)$value;
                    $isFk = isset($fkMap[$name]) && !empty($fkOptions[$name]);
                    $isEnum = $column['category'] === 'enum';
                    $isTextarea = in_array($column['baseType'], ['text', 'mediumtext', 'longtext', 'json', 'blob', 'mediumblob', 'longblob'], true)
                        || $column['category'] === 'json'
                        || ($column['category'] === 'string' && (int)$column['size'] > 255);
                    $isWide = $isTextarea || $isFk;
                    $placeholder = '';
                    if (!empty($column['autoIncrement'])) {
                        $placeholder = 'auto_increment';
                    } elseif ($column['allowNull']) {
                        $placeholder = 'NULL (оставьте пустым)';
                    } elseif ($column['defaultGenerated']) {
                        $placeholder = 'по умолчанию: ' . ($column['default'] !== null ? $column['default'] : 'CURRENT_TIMESTAMP');
                    } elseif ($column['default'] !== null) {
                        $placeholder = 'по умолчанию: ' . $column['default'];
                    } elseif ($column['category'] === 'json') {
                        $placeholder = '{"key": "value"}';
                    } elseif (in_array($column['baseType'], ['datetime', 'timestamp'], true)) {
                        $placeholder = '2026-01-31 12:00:00';
                    } elseif ($column['baseType'] === 'date') {
                        $placeholder = '2026-01-31';
                    } elseif ($column['baseType'] === 'time') {
                        $placeholder = '12:00:00';
                    }
                    $metaParts = [$column['dbType']];
                    $metaParts[] = $column['allowNull'] ? 'NULL' : 'NOT NULL';
                    if (!empty($column['primaryKey'])) {
                        $metaParts[] = 'PK';
                    }
                    if (!empty($column['autoIncrement'])) {
                        $metaParts[] = 'AUTO_INCREMENT';
                    }
                    if (!empty($column['defaultGenerated'])) {
                        $metaParts[] = 'default';
                    }
                    if (!empty($column['onUpdate'])) {
                        $metaParts[] = 'ON UPDATE';
                    }
                    ?>
                    <div class="db-field <?= $isWide ? 'db-field--wide' : '' ?> <?= $error !== '' ? 'has-error' : '' ?>">
                        <label class="db-field__label" for="<?= Html::encode($fieldId) ?>">
                            <span><?= Html::encode($name) ?></span>
                            <span class="db-field__type"><?= Html::encode(implode(' · ', $metaParts)) ?></span>
                        </label>

                        <?php if (!empty($column['autoIncrement'])): ?>
                            <input class="db-input" type="text" id="<?= Html::encode($fieldId) ?>" value="<?= Html::encode((string)($originalRow[$name] ?? '')) ?>" readonly disabled>
                        <?php elseif ($isFk): ?>
                            <?php
                            $options = $fkOptions[$name];
                            if ($valueString !== '' && !array_key_exists($valueString, $options)) {
                                $options = [$valueString => '#' . $valueString . ' (текущее значение)'] + $options;
                            }
                            ?>
                            <select class="db-input db-select" name="row[<?= Html::encode($name) ?>]" id="<?= Html::encode($fieldId) ?>">
                                <?php if ($column['allowNull']): ?>
                                    <option value="">— NULL —</option>
                                <?php endif; ?>
                                <?php foreach ($options as $optionValue => $optionLabel): ?>
                                    <option value="<?= Html::encode((string)$optionValue) ?>" <?= (string)$optionValue === $valueString ? 'selected' : '' ?>>
                                        <?= Html::encode((string)$optionLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php elseif ($isEnum): ?>
                            <select class="db-input db-select" name="row[<?= Html::encode($name) ?>]" id="<?= Html::encode($fieldId) ?>">
                                <?php if ($column['allowNull'] || $valueString === ''): ?>
                                    <option value="">— не выбрано / NULL —</option>
                                <?php endif; ?>
                                <?php foreach ($column['enumValues'] as $enumValue): ?>
                                    <option value="<?= Html::encode((string)$enumValue) ?>" <?= (string)$enumValue === $valueString ? 'selected' : '' ?>>
                                        <?= Html::encode((string)$enumValue) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php elseif ($isTextarea): ?>
                            <textarea class="db-input db-textarea" name="row[<?= Html::encode($name) ?>]" id="<?= Html::encode($fieldId) ?>" rows="4" placeholder="<?= Html::encode($placeholder) ?>"><?= Html::encode($valueString) ?></textarea>
                        <?php else: ?>
                            <input class="db-input" type="text" name="row[<?= Html::encode($name) ?>]" id="<?= Html::encode($fieldId) ?>" value="<?= Html::encode($valueString) ?>" placeholder="<?= Html::encode($placeholder) ?>">
                        <?php endif; ?>

                        <?php if ((string)$column['comment'] !== ''): ?>
                            <div class="db-field__hint"><?= Html::encode((string)$column['comment']) ?></div>
                        <?php endif; ?>
                        <?php if ($error !== ''): ?>
                            <div class="db-field__error"><?= Html::encode($error) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($generatedColumns !== []): ?>
                <p class="db-form-note">
                    Генерируемые колонки рассчитываются базой данных и не редактируются:
                    <span class="db-mono"><?= Html::encode(implode(', ', $generatedColumns)) ?></span>
                </p>
            <?php endif; ?>

            <div class="db-form-actions">
                <button type="submit" class="btn btn__blue"><?= $isUpdate ? 'Сохранить изменения' : 'Добавить запись' ?></button>
                <a class="btn btn__blue" href="<?= Html::encode($isUpdate && $rowToken ? Url::to(['/database/view', 'table' => $table, 'id' => $rowToken]) : Url::to(['/database/rows', 'table' => $table])) ?>">Отмена</a>
            </div>
        </form>
    </section>
</div>
