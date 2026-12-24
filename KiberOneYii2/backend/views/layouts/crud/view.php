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
/** @var array|null $profile */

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

// «Назад» возвращает на страницу-источник внутри панели (например, просмотр
// группы с активными фильтрами в query), иначе — на маршрут списка.
$backUrl = $indexRoute;
$referrer = (string)\Yii::$app->request->getReferrer();
if ($referrer !== '') {
    $referrerHost = parse_url($referrer, PHP_URL_HOST);
    $currentHost = parse_url(\Yii::$app->request->hostInfo, PHP_URL_HOST);
    $referrerPath = (string)parse_url($referrer, PHP_URL_PATH);
    if (
        is_string($referrerHost)
        && $referrerHost === $currentHost
        && strpos($referrerPath, '/pages/') !== 0
        && $referrerPath !== \Yii::$app->request->getPathInfo()
    ) {
        $backUrl = $referrer;
    }
}
?>
<div class="crud-view view__table f fdc g6">
    <div class="crud-view-header f fw-w faic fjcsb g6">
        <?php if (!empty($profile)): ?>
            <div class="profile-view-summary">
                <div class="profile-avatar-frame">
                    <?php if ($profile['avatar']): ?>
                        <?= Html::img($profile['avatar'], ['alt' => '', 'class' => 'profile-avatar-img']) ?>
                    <?php else: ?>
                        <svg aria-hidden="true"><use href="#icon-lk"></use></svg>
                    <?php endif; ?>
                </div>
                <div><h2><?= Html::encode($profile['name']) ?></h2><p><?= Html::encode($profile['role']) ?></p></div>
            </div>
        <?php else: ?>
            <span class="crud-record-name"><?= Html::encode($this->title) ?></span>
        <?php endif; ?>
        <div class="button__section f g6">
            <?php if ($showBack): ?>
                <?= Html::a('<svg aria-hidden="true"><use href="#icon-back-arrow"></use></svg>Назад', $backUrl, ['class' => 'btn btn__secondary']) ?>
            <?php endif; ?>
            <?php if ($id): ?>
                <?php foreach ($extraActions ?? [] as $action): ?>
                    <?php if (($action['visible'] ?? true) !== false): ?>
                        <?= Html::a($action['label'] ?? 'Действие', $action['url'] ?? ['index'], [
                            'class' => str_replace(['w-100', 'f-g-1'], '', $action['class'] ?? 'btn btn__secondary'),
                            'title' => $action['title'] ?? null,
                            'data' => $action['data'] ?? [],
                        ]) ?>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($showUpdate): ?>
                    <?= Html::a('<svg aria-hidden="true"><use href="#icon-edit"></use></svg>Изменить', $updateRoute, ['class' => 'btn btn__blue']) ?>
                <?php endif; ?>
                <?php if ($showDelete): ?>
                    <?= Html::a('<svg aria-hidden="true"><use href="#icon-trash"></use></svg>Удалить', $deleteRoute, [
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

    <div class="table__overflow">
        <?= DetailView::widget([
            'model' => $model,
            'options' => ['class' => 'table admin-detail-table'],
            'attributes' => $attributes ?? (is_array($model) ? array_keys($model) : array_keys($model->attributes)),
        ]) ?>
        <?= $extraContent ?? '' ?>
    </div>
</div>
