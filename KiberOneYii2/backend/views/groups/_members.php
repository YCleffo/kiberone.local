<?php

use backend\components\crud\CrudGridConfig;
use yii\grid\GridView;
use yii\helpers\Html;
use yii\helpers\Url;

/** @var \app\models\Groups $group */
/** @var string $memberSearch */
/** @var \yii\data\ActiveDataProvider $membersDataProvider */
?>
<section class="group-members-section">
    <div class="group-members-head f faic fjcsb g6">
        <h3>Участники группы</h3>
        <form method="get" class="f faic g6" action="<?= Html::encode(Url::to(['view', 'id' => $group->id])) ?>">
            <input type="hidden" name="id" value="<?= (int)$group->id ?>">
            <input type="text" name="member_q" value="<?= Html::encode($memberSearch) ?>"
                   placeholder="Поиск: имя, фамилия, почта" class="admin-grid-filter-input">
            <button type="submit" class="btn btn__secondary" title="Поиск" aria-label="Поиск">Найти</button>
            <?php if ($memberSearch !== ''): ?>
                <?= Html::a('Сбросить', ['view', 'id' => $group->id], ['class' => 'btn btn__secondary']) ?>
            <?php endif; ?>
        </form>
    </div>
    <?= GridView::widget([
        'id' => 'grid-view',
        'dataProvider' => $membersDataProvider,
        'layout' => '{items}{pager}',
        'options' => ['class' => 'grid-view'],
        'columns' => [
            CrudGridConfig::serialColumn(),
            [
                'label' => 'Ученик',
                'format' => 'raw',
                'headerOptions' => ['style' => 'min-width: 220px; text-align: left;'],
                'contentOptions' => ['style' => 'min-width: 220px; text-align: left;'],
                'value' => static function ($model) {
                    $student = $model->student;
                    if (!$student) {
                        return '<span class="not-set">(удалён)</span>';
                    }

                    return Html::a(
                        Html::encode(trim($student->first_name . ' ' . $student->last_name)),
                        ['users/view', 'id' => (int)$student->id]
                    );
                },
            ],
            [
                'label' => 'Статус',
                'format' => 'raw',
                'value' => static function ($model) {
                    $map = [
                        \app\models\StudentGroupMembership::STATUS_ACTIVE => 'Активен',
                        \app\models\StudentGroupMembership::STATUS_COMPLETED => 'Завершил',
                        \app\models\StudentGroupMembership::STATUS_TRANSFERRED => 'Переведён',
                    ];

                    return Html::encode($map[$model->status] ?? (string)$model->status);
                },
            ],
            [
                'attribute' => 'joined_at',
                'options' => ['style' => 'width: 1%;'],
            ],
            [
                'attribute' => 'left_at',
                'options' => ['style' => 'width: 1%;'],
            ],
            CrudGridConfig::actionColumn(
                static fn ($action, $model) => ['users/view', 'id' => (int)($model->student_id ?? 0)],
                '<div class="f g24">{view}</div>'
            ),
        ],
    ]) ?>
</section>