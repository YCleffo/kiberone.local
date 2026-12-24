<?php

/** @var yii\data\BaseDataProvider $dataProvider */

$pagination = $dataProvider !== null ? $dataProvider->getPagination() : null;

if ($pagination === null) {
    return;
}

// Паршал рендерится до GridView, а totalCount провайдер заполняет только в
// prepare(): запрашиваем его явно, иначе страница "из 0" и пустой ранний выход.
$totalCount = (int) $dataProvider->getTotalCount();
if ($totalCount === 0) {
    return;
}
$pagination->totalCount = $totalCount;

$page = (int) $pagination->page + 1;
$pageCount = max(1, (int) $pagination->pageCount);

// Одна страница — навигация не нужна: оставляем только общий счётчик.
if ($pageCount <= 1) {
    echo '<span class="index-count grid-pager__total">Всего ' . number_format($totalCount, 0, ',', ' ') . '</span>';
    return;
}
?>

<div class="grid-pager" data-grid-pager data-page="<?= $page ?>" data-page-count="<?= $pageCount ?>">
    <div class="grid-pager__nav">
        <button type="button" class="grid-pager__step" data-grid-pager-step="-1"
                data-tooltip="Предыдущая страница" aria-label="Предыдущая страница"<?= $page <= 1 ? ' disabled' : '' ?>>&#8249;</button>
        <label class="grid-pager__jump">
            <span>Стр.</span>
            <input type="number" class="grid-pager__input" data-grid-pager-input min="1" max="<?= $pageCount ?>"
                   value="<?= $page ?>" step="1" inputmode="numeric" aria-label="Номер страницы">
            <span>из <?= $pageCount ?></span>
        </label>
        <button type="button" class="grid-pager__step" data-grid-pager-step="1"
                data-tooltip="Следующая страница" aria-label="Следующая страница"<?= $page >= $pageCount ? ' disabled' : '' ?>>&#8250;</button>
    </div>
    <span class="index-count grid-pager__total">Всего <?= number_format((int) $pagination->totalCount, 0, ',', ' ') ?></span>
</div>