<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var array<string,int> $files */
/** @var string|null $selectedFile */
/** @var string $search */
/** @var array $lines */
/** @var int $total */
/** @var int $page */
/** @var int $pageCount */

$this->title = 'Файлы журналов';
$fileOptions = [];
foreach ($files as $name => $size) {
    $fileOptions[$name] = $name . ' · ' . Yii::$app->formatter->asShortSize($size);
}
$route = ['logs', 'file' => $selectedFile, 'search' => $search];
?>
<section class="admin-log-view">
    <div class="admin-log-toolbar">
        <?= Html::a('<svg aria-hidden="true"><use href="#icon-back-arrow"></use></svg>События безопасности', ['index'], ['class' => 'btn btn__secondary']) ?>
        <?= Html::beginForm(['logs'], 'get', ['class' => 'admin-log-filter']) ?>
            <?php if ($files): ?>
                <?= $this->render('@backend/views/layouts/_custom_select', [
                    'id' => 'admin-log-file',
                    'name' => 'file',
                    'options' => $fileOptions,
                    'selectedValue' => $selectedFile,
                    'title' => 'Файл журнала',
                    'containerClass' => 'custom-select-full admin-log-file-select',
                ]) ?>
            <?php endif; ?>
            <?= Html::input('search', 'search', $search, ['class' => 'admin-control', 'placeholder' => 'Поиск по журналу', 'aria-label' => 'Поиск по журналу']) ?>
            <?= Html::submitButton('Найти', ['class' => 'btn btn__blue', 'disabled' => !$files]) ?>
        <?= Html::endForm() ?>
    </div>
    <?php if (!$files): ?>
        <div class="admin-log-empty">Файлы журналов отсутствуют.</div>
    <?php else: ?>
        <div class="admin-log-meta">
            <span><?= Html::encode($selectedFile) ?> · <?= number_format($total, 0, ',', ' ') ?> строк</span>
            <div class="admin-log-pages">
                <?php if ($page < $pageCount): ?>
                    <?= Html::a('Старее', $route + ['page' => $page + 1], ['class' => 'btn btn__secondary']) ?>
                <?php endif; ?>
                <span><?= $page ?> / <?= $pageCount ?></span>
                <?php if ($page > 1): ?>
                    <?= Html::a('Новее', $route + ['page' => $page - 1], ['class' => 'btn btn__secondary']) ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="admin-log-scroll" tabindex="0" aria-label="Содержимое журнала">
            <?php if (!$lines): ?>
                <p class="admin-log-empty">Нет записей по запросу.</p>
            <?php endif; ?>
            <?php foreach ($lines as $line): ?>
                <?php $level = preg_match('/\[(error|warning|info|trace)\]/i', $line['text'], $matches) ? strtolower($matches[1]) : ''; ?>
                <div class="admin-log-line<?= $level ? ' admin-log-line--' . $level : '' ?>">
                    <span class="admin-log-number"><?= (int)$line['number'] ?></span>
                    <code><?php
                        if ($search === '') {
                            echo Html::encode($line['text']);
                        } else {
                            $parts = preg_split('/(' . preg_quote($search, '/') . ')/iu', $line['text'], -1, PREG_SPLIT_DELIM_CAPTURE);
                            foreach ($parts ?: [$line['text']] as $index => $part) {
                                echo $index % 2 === 1 ? Html::tag('mark', Html::encode($part)) : Html::encode($part);
                            }
                        }
                    ?></code>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php
$this->registerJs("$('#admin-log-file').on('change', function () { this.form.requestSubmit(); });");
?>
