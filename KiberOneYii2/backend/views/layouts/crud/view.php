<?php

use yii\helpers\Html;
use yii\widgets\DetailView;

/** @var yii\web\View $this */
/** @var yii\db\ActiveRecord|array $model */
/** @var array|null $attributes */
/** @var string|null $title */
/** @var bool|null $showBack */
/** @var bool|null $showUpdate */
/** @var bool|null $showDelete */
/** @var string|array|null $indexRoute */
/** @var string|array|null $updateRoute */
/** @var string|array|null $deleteRoute */
/** @var array|null $extraActions */

$this->title = $title ?? 'Детали записи';
$this->params['breadcrumbs'][] = $this->title;
\yii\web\YiiAsset::register($this);

$id = is_array($model) ? ($model['id'] ?? null) : ($model->id ?? null);
$showBack = $showBack ?? true;
$showUpdate = $showUpdate ?? true;
$showDelete = $showDelete ?? true;
$indexRoute = $indexRoute ?? ['index'];
$updateRoute = $updateRoute ?? ['update', 'id' => $id];
$deleteRoute = $deleteRoute ?? ['delete', 'id' => $id];
?>
<div class="crud-view view__table f fdc g6">
    <div class="crud-view-header f fw-w faic fjcsb g6">
        <h1 class="crud-page-title m-0"><?= Html::encode($this->title) ?></h1>

        <div class="button__section f g6">
            <?php if ($showBack): ?>
                <?= Html::a('Назад', $indexRoute, ['class' => 'btn btn__blue']) ?>
            <?php endif; ?>
            <?php if ($id): ?>
                <?php foreach ($extraActions ?? [] as $action): ?>
                    <?php if (($action['visible'] ?? true) !== false): ?>
                        <?= Html::a($action['label'] ?? 'Действие', $action['url'] ?? ['index'], [
                            'class' => $action['class'] ?? 'btn btn__blue',
                            'title' => $action['title'] ?? null,
                            'data' => $action['data'] ?? [],
                        ]) ?>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($showUpdate): ?>
                    <?= Html::a('Редактировать', $updateRoute, ['class' => 'btn btn__blue']) ?>
                <?php endif; ?>
                <?php if ($showDelete): ?>
                    <?= Html::a('Удалить', $deleteRoute, [
                        'class' => 'btn btn__red',
                        'data' => [
                            'confirm' => 'Вы уверены, что хотите удалить этот элемент?',
                            'method' => 'post',
                        ],
                    ]) ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <?= DetailView::widget([
        'model' => $model,
        'attributes' => $attributes ?? (is_array($model) ? array_keys($model) : array_keys($model->attributes)),
    ]) ?>
</div>
