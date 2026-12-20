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
?>
<div class="crud-index">
    <div class="index-page-heading">
        <h1 class="index-title"><?= Html::encode($this->title) ?></h1>
        <span class="index-count">Всего <?= number_format((int)$dataProvider->getTotalCount(), 0, ',', ' ') ?></span>
    </div>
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
