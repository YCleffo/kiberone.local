<?php

use yii\helpers\Html;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var string $action */
/** @var array $fields */
/** @var array $dateRange */

$action = isset($action) ? Url::to($action) : '';
$fields = $fields ?? [];
$dateRange = $dateRange ?? [];
?>

<div class="settings-drawer" id="filterDrawer">
    <div class="settings-drawer-backdrop" id="filterDrawerBackdrop"></div>
    <div class="settings-drawer-content filter-drawer-content">
        <form method="GET" action="<?= Html::encode($action) ?>" id="filterForm" class="filter-form f fdc h-100">
            <!-- Keep other non-filter params like sort, search, pageSize -->
            <?php foreach (Yii::$app->request->get() as $key => $val): ?>
                <?php if (!isset($fields[$key]) && !in_array($key, ['from', 'to', 'page']) && $key !== 'search'): ?>
                    <?php if (is_array($val)): ?>
                        <?php foreach ($val as $item): ?>
                            <?= Html::hiddenInput($key . '[]', $item) ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?= Html::hiddenInput($key, $val) ?>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endforeach; ?>

            <div class="settings-drawer-header">
                <h3>Фильтры поиска</h3>
                <button type="button" class="settings-drawer-close" id="filterDrawerClose" aria-label="Закрыть">
                    <svg class="settings-drawer-close-icon">
                        <use xlink:href="#icon-close-small"></use>
                    </svg>
                </button>
            </div>

            <div class="settings-drawer-body filter-drawer-body">
                <?php foreach ($fields as $name => $config): ?>
                    <div class="settings-group">
                        <h4 class="settings-group-title filter-field-title"><?= Html::encode($config['label']) ?></h4>

                        <?php if ($config['type'] === 'select'): ?>
                            <?= $this->render('@backend/views/layouts/_custom_select', [
                                'id' => 'filter-' . $name,
                                'name' => $name,
                                'options' => $config['options'],
                                'selectedValue' => Yii::$app->request->get($name, ''),
                                'containerClass' => 'custom-select-full',
                                'title' => $config['label']
                            ]) ?>
                        <?php else: ?>
                            <input type="<?= Html::encode($config['type']) ?>"
                                name="<?= Html::encode($name) ?>"
                                class="input w-100 filter-input"
                                placeholder="<?= Html::encode($config['placeholder'] ?? 'Введите значение...') ?>"
                                value="<?= Html::encode(Yii::$app->request->get($name, '')) ?>">
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <?php if (!empty($dateRange)): ?>
                    <div class="settings-group">
                        <h4 class="settings-group-title filter-field-title">Период событий</h4>
                        <div class="filter-range">
                            <input type="datetime-local"
                                name="from"
                                class="input f1 filter-range-input"
                                value="<?= Html::encode(Yii::$app->request->get('from', '')) ?>">
                            <input type="datetime-local"
                                name="to"
                                class="input f1 filter-range-input"
                                value="<?= Html::encode(Yii::$app->request->get('to', '')) ?>">
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="settings-group settings-drawer-footer settings-drawer-footer--padded filter-actions">
                <button type="submit" class="btn btn__blue w-100 settings-drawer-link">
                    Применить
                </button>
                <a href="<?= Html::encode($action) ?>" class="btn btn__red w-100 settings-drawer-link">
                    Сбросить всё
                </a>
            </div>
        </form>
    </div>
</div>

<?php
$this->registerJs("
    const filterDrawer = document.getElementById('filterDrawer');
    const filterDrawerClose = document.getElementById('filterDrawerClose');
    const filterDrawerBackdrop = document.getElementById('filterDrawerBackdrop');

    $(document).on('click', '.js-filter-toggle', function(e) {
        e.preventDefault();
        if (filterDrawer) {
            filterDrawer.style.display = 'block';
            filterDrawer.offsetHeight; // force reflow
            filterDrawer.classList.add('is-open');
        }
    });

    function closeFilterDrawer() {
        if (filterDrawer) {
            filterDrawer.classList.remove('is-open');
            setTimeout(() => {
                if (!filterDrawer.classList.contains('is-open')) {
                    filterDrawer.style.display = 'none';
                }
            }, 300);
        }
    }

    if (filterDrawerClose) filterDrawerClose.addEventListener('click', closeFilterDrawer);
    if (filterDrawerBackdrop) filterDrawerBackdrop.addEventListener('click', closeFilterDrawer);
");
?>
