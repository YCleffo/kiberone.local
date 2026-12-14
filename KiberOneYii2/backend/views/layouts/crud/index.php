<?php

use backend\components\crud\CrudGridConfig;
use yii\grid\GridView;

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
?>
<div class="crud-index">

    <?= $this->render('@backend/views/layouts/_grid_header.php', $headerParams) ?>

    <?php if (!empty($filterDrawerParams)): ?>
        <?= $this->render('@backend/views/layouts/_filter_drawer.php', $filterDrawerParams) ?>
    <?php endif; ?>

    <div class="table__overflow">
        <?= GridView::widget(array_merge([
            'dataProvider' => $dataProvider,
            'filterModel' => $searchModel ?? null,
            'summary' => false,
            'filterSelector' => '#page-size',
            'columns' => $columns ?? [
                CrudGridConfig::serialColumn(),
                'id',
                CrudGridConfig::actionColumn(),
            ],
        ], $gridOptions ?? [])); ?>
    </div>
</div>
