<?php

use yii\helpers\Html;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var string $title */
/** @var bool $showAdd */
/** @var bool $showSearch */
/** @var bool $showFilters */
/** @var bool $showPageSize */
/** @var yii\data\BaseDataProvider|null $dataProvider */
/** @var string|null $emptyTitle */
/** @var string|null $emptyText */
/** @var string|null $emptyIcon */
/** @var string|null $exportUrl */

if (!isset($showAdd)) {
    $showAdd = true;
}
if (!isset($showSearch)) {
    $showSearch = true;
}
if (!isset($showFilters)) {
    $showFilters = false;
}
if (!isset($showPageSize)) {
    $showPageSize = true;
}
if (!isset($dataProvider)) {
    $dataProvider = null;
}

$hasMeaningfulValue = function (mixed $value) use (&$hasMeaningfulValue): bool {
    if (is_array($value)) {
        foreach ($value as $nestedValue) {
            if ($hasMeaningfulValue($nestedValue)) {
                return true;
            }
        }

        return false;
    }

    return $value !== null && trim((string)$value) !== '';
};

$requestParams = Yii::$app->request->get();
$hasQueryState = false;
$hasContentFilters = false;

foreach ($requestParams as $key => $value) {
    if ($key !== 'page' && $hasMeaningfulValue($value)) {
        $hasQueryState = true;
    }

    if (!in_array($key, ['page', 'pageSize', 'per-page', 'sort'], true) && $hasMeaningfulValue($value)) {
        $hasContentFilters = true;
    }
}

$isInitialEmpty = $dataProvider !== null
    && (int)$dataProvider->getTotalCount() === 0
    && !$hasContentFilters;

if ($isInitialEmpty) {
    $showSearch = false;
    $showFilters = false;
    $showPageSize = false;
    $hasQueryState = false;
}
?>

<div class="f fjcsb faic g12 fw-w header__controlls index-header">
    <?php if ($showSearch): ?>
        <div class="f g6 f-g-1 search-container">
            <input type="search" id="searchInput" class="input f-g-1 h-44 index-search-input"
                placeholder="<?= Html::encode($searchPlaceholder ?? 'Поиск по списку') ?>"
                aria-label="<?= Html::encode($searchPlaceholder ?? 'Поиск по списку') ?>"
                value="<?= Html::encode(Yii::$app->request->get('search', '')) ?>">
            <button type="button" id="searchBtn" class="btn btn__blue btn__secondary">Найти</button>
        </div>
    <?php endif; ?>

    <div class="f g6 fw-w index-header__actions">
        <?php if ($showFilters): ?>
            <?= Html::button('Фильтры', [
                'class' => 'btn btn__blue btn__secondary js-filter-toggle',
            ]) ?>
        <?php endif; ?>

        <?php if (!empty($exportUrl)): ?>
            <?= Html::a('Экспорт CSV', $exportUrl, [
                'class' => 'btn btn__blue btn__secondary',
                'target' => '_blank',
                'rel' => 'noopener',
            ]) ?>
        <?php endif; ?>

        <?php if ($showAdd): ?>
            <?= Html::a('Добавить', ['create'], ['class' => 'btn btn__blue', 'id' => 'addRecordBtn']) ?>
        <?php endif; ?>

        <div class="form-group delete-button is-hidden">
            <?= Html::button('Удалить', [
                'class' => 'btn btn__red',
                'id' => 'deleteSelectedBtn'
            ]) ?>
        </div>

        <?= Html::a('Сбросить', ['index'], [
            'class' => 'btn btn__blue btn__secondary reset-button' . ($hasQueryState ? '' : ' is-hidden'),
        ]) ?>

        <?php if ($showPageSize): ?>
            <?= $this->render('_custom_select', [
                'id' => 'page-size',
                'name' => 'pageSize',
                'options' => [
                    10 => 10,
                    20 => 20,
                    50 => 50,
                    100 => 100,
                ],
                'selectedValue' => Yii::$app->request->get('pageSize', 50),
                'title' => 'Записей на страницу'
            ]) ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($isInitialEmpty): ?>
    <?= $this->render('@backend/views/layouts/_empty_state.php', [
        'emptyTitle' => $emptyTitle ?? 'Тут пока пусто',
        'emptyText' => $emptyText ?? 'Записи ещё не добавлены',
        'emptyIcon' => $emptyIcon ?? 'icon-empty-list',
    ]) ?>
<?php endif; ?>

<?php
$this->registerJs("
    $('#searchBtn').on('click', function () {
        const searchTerm = $('#searchInput').val();
        let url = new URL(window.location.href);
        if (searchTerm) {
            url.searchParams.set('search', searchTerm);
        } else {
            url.searchParams.delete('search');
        }
        url.searchParams.set('page', 1);
        window.location.href = url.toString();
    });

    $('#searchInput').on('keypress', function (e) {
        if (e.which === 13) {
            $('#searchBtn').click();
        }
    });

    $('#page-size').on('change', function () {
        let url = new URL(window.location.href);
        url.searchParams.set('pageSize', $(this).val());
        url.searchParams.set('page', 1);
        window.location.href = url.toString();
    });

    function toggleDeleteButton() {
        const checkedCount = $('input[name=\"selection[]\"]:checked').length;
        if (checkedCount > 0) {
            $('.delete-button').removeClass('is-hidden');
            $('#addRecordBtn').addClass('is-hidden');
            $('.reset-button').removeClass('is-hidden');
        } else {
            $('.delete-button').addClass('is-hidden');
            $('#addRecordBtn').removeClass('is-hidden');
            if (!window.location.search.includes('search=') && !window.location.search.includes('sort=') && !window.location.search.includes('pageSize=')) {
                $('.reset-button').addClass('is-hidden');
            }
        }
    }

    $(document).on('change', 'input[name=\"selection[]\"], input[name=\"selection_all\"]', function () {
        toggleDeleteButton();
    });

    $('#deleteSelectedBtn').on('click', async function () {
        const selectedIds = $('input[name=\"selection[]\"]:checked').map(function () {
            return $(this).val();
        }).get();

        if (selectedIds.length === 0) return;

        if (!await window.KiberOneConfirm('Вы уверены, что хотите удалить выбранные записи?')) return;

        const form = $('<form>', { method: 'POST', action: '" . Url::to(['delete-multiple']) . "' }).appendTo('body');
        selectedIds.forEach(function (id) {
            $('<input>', { type: 'hidden', name: 'selection[]', value: id }).appendTo(form);
        });
        $('<input>', { type: 'hidden', name: '" . Yii::$app->request->csrfParam . "', value: '" . Yii::$app->request->getCsrfToken() . "' }).appendTo(form);
        form[0].submit();
    });

    toggleDeleteButton();
");
?>
