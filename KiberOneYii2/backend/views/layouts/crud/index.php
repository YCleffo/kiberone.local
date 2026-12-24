<?php

use backend\components\crud\CrudGridConfig;
use yii\grid\GridView;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var yii\base\Model|null $searchModel */
/** @var array|null $columns */
/** @var string|null $title */
/** @var array|null $headerParams */
/** @var array|null $gridOptions */
/** @var array|null $filterDrawerParams */

$this->title = $title ?? 'Список';
$this->params['breadcrumbs'][] = $this->title;

$headerParams = $headerParams ?? [
    'showAdd' => true,
    'showSearch' => true,
];
$headerParams['dataProvider'] = $dataProvider;

$hasFilterState = false;
foreach (Yii::$app->request->get() as $key => $value) {
    if (in_array($key, ['page', 'pageSize', 'per-page'], true)) {
        continue;
    }
    if (is_array($value) ? $value !== [] : trim((string) $value) !== '') {
        $hasFilterState = true;
        break;
    }
}

$emptyText = '<div class="grid-empty-state"><span>Ничего не найдено.</span>'
    . ($hasFilterState
        ? Html::a('Сбросить фильтры', ['index'], ['class' => 'btn btn__blue'])
        : '')
    . '</div>';
?>
<div class="crud-index">
    <?= $this->render('@backend/views/layouts/_grid_header.php', $headerParams) ?>

    <?php if (!empty($filterDrawerParams)): ?>
        <?= $this->render('@backend/views/layouts/_filter_drawer.php', $filterDrawerParams) ?>
    <?php endif; ?>

    <div class="table__overflow">
        <?= GridView::widget(array_merge([
            'dataProvider' => $dataProvider,
            // Построчные фильтры убраны: поиск единой строкой в шапке + drawer-фильтры.
            'summary' => false,
            'layout' => '{items}',
            'emptyText' => $emptyText,
            'columns' => $columns ?? [
                CrudGridConfig::serialColumn(),
                'id',
                CrudGridConfig::actionColumn(),
            ],
        ], $gridOptions ?? [])); ?>
    </div>
</div>
