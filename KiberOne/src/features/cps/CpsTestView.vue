<script setup>
import { computed, ref } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import '@/features/games/public/GameUi.css'
import { useSelectionSet } from '@/shared/lib/composables/useSelectionSet.js'
import { useCpsSession, calculateCps, CPS_TIME_TARGETS, CPS_CLICK_TARGETS } from './useCpsSession.js'
import { useCpsResults } from './useCpsResults.js'

const {
    records, personalBests, loading, saving, failure, pending,
    addResult, loadHistory, deleteResult, deleteSelected, clearHistory
} = useCpsResults()

const {
    mode, target, targets, status, running, clicks, elapsedMs, result, cps, progress,
    registerClick, restart, setMode, setTarget
} = useCpsSession(addResult)

const activeTab = ref('test')
const tabs = [
    { value: 'test', label: 'Тест' },
    { value: 'records', label: 'Рекорды' }
]
const modes = [
    { value: 'time', label: 'На время' },
    { value: 'clicks', label: 'На количество' }
]
const targetOptions = computed(() => targets.value.map(value => ({
    value,
    label: mode.value === 'time' ? `${value} с` : String(value)
})))
const trainingRecord = computed(() => personalBests.value.find(row =>
    row.mode === mode.value && row.target === target.value
))
const timeDisplay = computed(() => mode.value === 'time'
    ? Math.max(0, target.value - elapsedMs.value / 1000)
    : elapsedMs.value / 1000)
const displayedCps = computed(() => status.value === 'finished'
    ? calculateCps(result.value.clicks, result.value.elapsed_ms)
    : elapsedMs.value >= 250 ? cps.value : 0)
const clickPluralRules = new Intl.PluralRules('ru')
const clickForms = { one: 'клик', few: 'клика', many: 'кликов', other: 'кликов' }
const formatClicks = (value) => `${value} ${clickForms[clickPluralRules.select(value)]}`
const recordLabel = (record) => record.mode === 'time'
    ? formatClicks(record.clicks)
    : `${(record.elapsed_ms / 1000).toFixed(2)} с`
const resultPending = computed(() => result.value &&
    pending.value.some(row => row.attempt_id === result.value.attempt_id))
const recordGroups = computed(() => [
    { mode: 'time', title: 'На время', targets: CPS_TIME_TARGETS },
    { mode: 'clicks', title: 'На количество', targets: CPS_CLICK_TARGETS }
].map(group => ({
    ...group,
    entries: group.targets.map(value => ({
        target: value,
        record: personalBests.value.find(row => row.mode === group.mode && row.target === value)
    }))
})))
const historyColumns = [
    { key: 'selection', label: '', width: '48px', align: 'center' },
    { key: 'date', label: 'Дата', width: 'minmax(130px, 1fr)' },
    { key: 'mode', label: 'Режим', width: 'minmax(110px, 1fr)' },
    { key: 'clicks', label: 'Клики', width: 'minmax(72px, 0.6fr)' },
    { key: 'time', label: 'Время', width: 'minmax(80px, 0.7fr)' },
    { key: 'cps', label: 'CPS', width: 'minmax(70px, 0.6fr)' },
    { key: 'actions', label: '', width: '64px', align: 'center' }
]

function formatDate(value) {
    const date = new Date(String(value).replace(' ', 'T'))
    return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString('ru-RU', {
        day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit'
    })
}

function preventRepeatedKey(event) {
    if (event.repeat) event.preventDefault()
}

const recordSelection = useSelectionSet(records, { getId: (row) => row.id ?? row.attempt_id })

const removeSelectedRecords = async () => {
    const rows = recordSelection.selectedItems.value
    await deleteSelected(rows)
    recordSelection.clearSelection({ notify: false })
}
</script>

<template>
    <div class="game-view cps-page f fdc" :class="{ 'app-table-scroll-region': activeTab === 'records' }">
        <div class="cps-page-header f faic fjcsb g12 fw">
            <AppTabs
                v-model="activeTab"
                :items="tabs"
                :disabled="running"
                variant="pills"
                aria-label="Разделы теста CPS"
            />
        </div>

        <div v-if="failure" class="cps-status f faic fjcsb g12 fw" role="status">
            <span>{{ failure }}</span>
            <AppButton variant="secondary" size="sm" :loading="loading || saving" @click="loadHistory">
                Повторить
            </AppButton>
        </div>

        <template v-if="activeTab === 'test'">
            <div class="cps-layout">
                <section class="cps-panel f fdc">
                    <div class="cps-options f fdc falis g12">
                        <AppTabs
                            :model-value="mode"
                            :items="modes"
                            :disabled="running"
                            variant="pills"
                            aria-label="Режим теста"
                            @update:model-value="setMode"
                        />
                        <AppTabs
                            :model-value="target"
                            :items="targetOptions"
                            :disabled="running"
                            variant="pills"
                            :aria-label="mode === 'time' ? 'Длительность теста' : 'Количество кликов'"
                            @update:model-value="setTarget"
                        />
                    </div>

                    <div class="cps-stats">
                        <div class="cps-stat f fdc faic g4">
                            <span>Клики в секунду</span>
                            <strong data-testid="cps-value">{{ displayedCps.toFixed(2) }}</strong>
                            <small>CPS</small>
                        </div>
                        <div class="cps-stat f fdc faic g4">
                            <span>Клики</span>
                            <strong data-testid="cps-count">{{ clicks }}</strong>
                            <small>{{ mode === 'clicks' ? `из ${target}` : 'всего' }}</small>
                        </div>
                        <div class="cps-stat f fdc faic g4">
                            <span>{{ mode === 'time' ? 'Осталось' : 'Время' }}</span>
                            <strong data-testid="cps-time">{{ timeDisplay.toFixed(2) }}</strong>
                            <small>секунд</small>
                        </div>
                    </div>

                    <div class="cps-progress" role="progressbar" aria-label="Прогресс теста" :aria-valuenow="Math.round(progress * 100)" aria-valuemin="0" aria-valuemax="100">
                        <div :style="{ width: `${progress * 100}%` }" />
                    </div>

                    <AppButton
                        v-if="status !== 'finished'"
                        class="cps-click-area f fdc faic fjcc g12"
                        aria-label="Зона кликов"
                        :class="{ 'cps-click-area--running': running }"
                        @click="registerClick"
                        @keydown.enter="preventRepeatedKey"
                        @keydown.space="preventRepeatedKey"
                        @contextmenu.prevent
                        @dblclick.prevent
                    >
                        <AppIcon name="cursor-on" :size="56" />
                        <strong>{{ running ? 'Кликайте быстрее!' : 'Нажмите, чтобы начать' }}</strong>
                        <span v-if="!running">
                            {{ mode === 'time' ? `У вас ${target} с` : `Сделайте ${formatClicks(target)} как можно быстрее` }}
                        </span>
                    </AppButton>

                    <div v-else class="cps-click-area cps-result f fdc faic fjcc g12" role="status">
                        <AppIcon name="check-circle" :size="40" />
                        <strong>Тест завершён</strong>
                        <div class="cps-result-value">{{ displayedCps.toFixed(2) }} <small>CPS</small></div>
                        <span>{{ formatClicks(clicks) }} за {{ (result.elapsed_ms / 1000).toFixed(2) }} с</span>
                        <span v-if="resultPending" class="cps-muted">{{ saving ? 'Сохранение результата…' : 'Ожидает сохранения' }}</span>
                    </div>

                    <div class="cps-actions f faic fjcsb g12 fw">
                        <span class="cps-muted">Таймер начинается с первого клика.</span>
                        <AppButton variant="primary" icon="reset-icon" :icon-size="18" @click="restart">
                            {{ status === 'finished' ? 'Ещё раз' : 'Начать заново' }}
                        </AppButton>
                    </div>
                </section>

                <aside class="cps-panel cps-personal f fdc">
                    <div class="f faic g12">
                        <AppIcon name="clock" :size="28" />
                        <h2>Личный рекорд</h2>
                    </div>
                    <span class="cps-muted">{{ mode === 'time' ? `За ${target} с` : formatClicks(target) }}</span>
                    <div class="cps-personal-score">
                        {{ trainingRecord ? trainingRecord.cps.toFixed(2) : '—' }}
                        <small>CPS</small>
                    </div>
                    <span v-if="trainingRecord">{{ recordLabel(trainingRecord) }}</span>
                    <span v-else class="cps-muted">Завершите первую попытку</span>
                    <AppButton variant="outline" block @click="activeTab = 'records'" :disabled="running">
                        Все рекорды
                    </AppButton>
                </aside>
            </div>
        </template>

        <template v-else>
            <section v-for="group in recordGroups" :key="group.mode" class="cps-panel f fdc">
                <h2>{{ group.title }}</h2>
                <div class="cps-record-grid">
                    <div v-for="entry in group.entries" :key="entry.target" class="cps-record-item f fdc g6">
                        <span class="cps-muted">{{ entry.target }} {{ group.mode === 'time' ? 'с' : 'кликов' }}</span>
                        <strong>{{ entry.record ? recordLabel(entry.record) : '—' }}</strong>
                        <small v-if="entry.record">{{ entry.record.cps.toFixed(2) }} CPS</small>
                    </div>
                </div>
            </section>
            <section class="cps-panel f fdc">
                <header class="f faic fjcsb g12 fw">
                    <h2>История попыток</h2>
                    <div class="f faic g8">
                        <AppButton
                            variant="danger"
                            size="sm"
                            :disabled="!recordSelection.hasSelection.value || loading || saving"
                            @click="removeSelectedRecords"
                        >Удалить выбранные</AppButton>
                        <AppButton
                            variant="danger"
                            size="sm"
                            :disabled="!records.length || loading || saving"
                            @click="clearHistory"
                        >Очистить</AppButton>
                    </div>
                </header>
                <AppDataTable
                    class="cps-history"
                    :columns="historyColumns"
                    :rows="records"
                    :loading="loading"
                    :empty="!records.length"
                    empty-title="Пока нет результатов"
                >
                    <template #header="{ column }">
                        <AppCheckbox
                            v-if="column.key === 'selection'"
                            :model-value="recordSelection.isAllSelected.value"
                            id="cps-history-select-all"
                            :disabled="!records.length || loading || saving"
                            aria-label="Выбрать все результаты"
                            @update:model-value="recordSelection.toggleSelectAll(records)"
                            @click.stop
                        />
                        <span v-else>{{ column.label }}</span>
                    </template>
                    <template #cell-selection="{ row }">
                        <AppCheckbox
                            :model-value="recordSelection.isSelected(row)"
                            :id="`cps-history-row-${row.id}`"
                            :disabled="loading || saving"
                            :aria-label="`Выбрать результат от ${formatDate(row.created_at)}`"
                            @update:model-value="recordSelection.toggleSelect(row)"
                        />
                    </template>
                    <template #cell-date="{ row }">
                        {{ formatDate(row.created_at) }}
                        <small v-if="row.pending" class="cps-muted"> · ожидает сохранения</small>
                    </template>
                    <template #cell-mode="{ row }">{{ row.target }} {{ row.mode === 'time' ? 'с' : 'кликов' }}</template>
                    <template #cell-time="{ row }">{{ (row.elapsed_ms / 1000).toFixed(2) }} с</template>
                    <template #cell-cps="{ row }"><strong>{{ row.cps.toFixed(2) }}</strong></template>
                    <template #cell-actions="{ row }">
                        <AppButton
                            variant="danger"
                            size="sm"
                            icon-only
                            icon="trash"
                            :icon-size="16"
                            aria-label="Удалить результат"
                            :disabled="loading || saving"
                            @click="deleteResult(row)"
                        />
                    </template>
                </AppDataTable>
            </section>
        </template>
    </div>
</template>

<style scoped>
/* Контейнер страницы — общий .game-view (GameUi.css): отступы, прокрутка и
   цвет текста едины со всеми играми и тренажёрами. */
.cps-page h2 {
    font-size: var(--font-size-16);
    font-weight: 600;
}

.cps-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(220px, 290px);
    align-items: start;
    gap: var(--gap-16);
}

.cps-panel {
    min-width: 0;
    padding: var(--padding-16);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    gap: var(--gap-16);
}

.cps-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--gap-8);
}

.cps-stat {
    min-width: 0;
    padding: var(--padding-12) var(--padding-6);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    text-align: center;
}

.cps-stat span,
.cps-stat small,
.cps-muted {
    font-size: var(--font-size-12);
    color: var(--text-muted);
}

.cps-stat strong {
    font-size: clamp(var(--font-size-20), 3vw, 36px);
    font-weight: 600;
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.cps-progress {
    height: 5px;
    overflow: hidden;
    border-radius: var(--ui-pill-radius);
    background: var(--surface-primary);
}

.cps-progress > div {
    height: 100%;
    background: var(--interactive-color);
    border-radius: inherit;
}

.cps-click-area {
    height: clamp(210px, 30vh, 320px);
    width: 100%;
    padding: var(--padding-24);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
    border-radius: var(--ui-radius);
    color: var(--interactive-color);
    touch-action: manipulation;
    user-select: none;
    text-align: center;
    flex-shrink: 0;
    transition: none;
}

.cps-click-area--running {
    background: var(--surface-selected);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
}

.cps-click-area:active:not(.cps-result) {
    background: var(--surface-selected);
}

.cps-click-area > strong {
    font-size: var(--font-size-20);
    font-weight: 600;
}

.cps-click-area > span {
    font-size: var(--font-size-13);
    color: var(--text-muted);
}

.cps-result-value,
.cps-personal-score {
    font-size: clamp(32px, 5vw, 56px);
    line-height: 1.2;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.cps-result-value small,
.cps-personal-score small {
    font-size: var(--font-size-14);
    font-weight: 500;
    color: var(--text-muted);
}

.cps-personal {
    align-self: stretch;
}

.cps-personal :deep(.btn) {
    margin-top: auto;
}

.cps-status {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    font-size: var(--font-size-13);
}

.cps-record-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(125px, 1fr));
    gap: var(--gap-8);
}

.cps-record-item {
    min-height: 85px;
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
}

.cps-record-item strong {
    font-size: var(--font-size-16);
}

.cps-record-item small {
    color: var(--text-muted);
    font-size: var(--font-size-12);
}

@media (max-width: 1040px) {
    .cps-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .cps-personal {
        align-self: auto;
    }
}

@media (max-width: 540px) {
    .cps-panel {
        padding: var(--padding-12);
    }

    .cps-stat span {
        font-size: var(--font-size-11);
    }

    .cps-click-area {
        height: 220px;
    }

    .cps-record-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .cps-record-item {
        min-height: 72px;
        padding: var(--padding-8);
    }
}
</style>
