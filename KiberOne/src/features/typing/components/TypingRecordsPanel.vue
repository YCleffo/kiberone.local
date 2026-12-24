<script setup>
import { computed } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import { useSelectionSet } from '@/shared/lib/composables/useSelectionSet.js'
import {
    TYPING_SUBMODE_LABELS,
    buildWpmChartGeometry,
    formatTypingSeconds
} from '../public/typingEngine.js'

const props = defineProps({
    history: {
        type: Array,
        default: () => []
    }
})

const emit = defineEmits(['clear', 'back', 'remove-row', 'remove-rows'])

const selection = useSelectionSet(() => props.history || [])

const formatHistoryDate = (iso) => {
    try {
        return new Date(iso).toLocaleString('ru-RU', {
            day: '2-digit',
            month: '2-digit',
            hour: '2-digit',
            minute: '2-digit'
        })
    } catch {
        return ''
    }
}

const recordsSummary = computed(() => {
    const items = props.history || []
    if (items.length === 0) {
        return { total: 0, bestWpm: 0, bestAccuracy: 0, avgWpm: 0, bestConsistency: 0 }
    }
    const bestWpm = Math.max(...items.map((item) => Number(item.wpm) || 0))
    const bestAccuracy = Math.max(...items.map((item) => Number(item.accuracy) || 0))
    const bestConsistency = Math.max(...items.map((item) => Number(item.consistency) || 0))
    const avgWpm = Math.round(
        items.reduce((sum, item) => sum + (Number(item.wpm) || 0), 0) / items.length
    )
    return { total: items.length, bestWpm, bestAccuracy, avgWpm, bestConsistency }
})

const historyChartPoints = computed(() => {
    if ((props.history || []).length < 2) return null
    const samples = [...props.history]
        .slice(0, 30)
        .reverse()
        .map((item, index) => ({
            second: index + 1,
            wpm: Number(item.wpm || 0),
            rawWpm: Number(item.rawWpm || item.wpm || 0),
            errors: Number(item.errors || 0)
        }))
    return buildWpmChartGeometry(samples)
})

const historyColumns = [
    { key: 'selection', label: '', width: '48px', align: 'center' },
    { key: 'wpm', label: 'WPM', width: '0.6fr', minWidth: 56 },
    { key: 'accuracy', label: 'Точность', width: '0.8fr', minWidth: 78 },
    { key: 'modeLabel', label: 'Режим', width: '1fr', minWidth: 96 },
    { key: 'languageLabel', label: 'Язык', width: '0.6fr', minWidth: 56 },
    { key: 'timeLabel', label: 'Время', width: '0.7fr', minWidth: 64 },
    { key: 'dateLabel', label: 'Дата', width: '1.4fr', minWidth: 128 },
    { key: 'actions', label: 'Действия', width: '0.6fr', minWidth: 76, align: 'center' }
]

const historyRows = computed(() =>
    (props.history || []).slice(0, 50).map((item) => ({
        ...item,
        modeLabel: TYPING_SUBMODE_LABELS[item.submode] || item.submode,
        languageLabel: String(item.language || '').toUpperCase(),
        timeLabel: formatTypingSeconds(item.elapsedSeconds),
        dateLabel: formatHistoryDate(item.completedAt)
    }))
)
</script>

<template>
    <section class="typing-records f fdc">
        <div class="typing-records__head f faic fjcsb g12 fw">
            <div>
                <span class="typing-result__eyebrow">Статистика</span>
                <h2>Мои рекорды и график</h2>
            </div>
            <div class="f faic g8">
                <AppButton
                    v-if="selection.hasSelection.value"
                    type="button"
                    variant="danger"
                    size="sm"
                    @click="emit('remove-rows', selection.selectedItems.value); selection.clearSelection({ notify: false })"
                >
                    Удалить выбранные
                </AppButton>
                <AppButton
                    v-if="history.length"
                    type="button"
                    variant="secondary"
                    @click="emit('clear')"
                >
                    Очистить историю
                </AppButton>
                <AppButton type="button" variant="primary" @click="emit('back')">
                    К печати
                </AppButton>
            </div>
        </div>

        <template v-if="history.length">
            <div class="typing-records__cards g12">
                <div class="typing-records__card f fdc g4">
                    <span class="typing-records__card-label">Лучший WPM</span>
                    <strong>{{ Math.round(recordsSummary.bestWpm) }}</strong>
                </div>
                <div class="typing-records__card f fdc g4">
                    <span class="typing-records__card-label">Лучшая точность</span>
                    <strong>{{ Math.round(recordsSummary.bestAccuracy) }}%</strong>
                </div>
                <div class="typing-records__card f fdc g4">
                    <span class="typing-records__card-label">Средняя скорость</span>
                    <strong>{{ recordsSummary.avgWpm }} WPM</strong>
                </div>
                <div class="typing-records__card f fdc g4">
                    <span class="typing-records__card-label">Сессий всего</span>
                    <strong>{{ recordsSummary.total }}</strong>
                </div>
            </div>

            <div
                v-if="historyChartPoints"
                class="typing-result__chart typing-history__chart f fdc"
            >
                <svg viewBox="0 0 600 165" role="img" aria-label="График рекордов">
                    <line x1="20" y1="145" x2="580" y2="145" class="typing-chart__axis" />
                    <polyline
                        :points="historyChartPoints.rawPolyline"
                        class="typing-chart__raw"
                        fill="none"
                    />
                    <polyline
                        :points="historyChartPoints.wpmPolyline"
                        class="typing-chart__wpm"
                        fill="none"
                    />
                </svg>
                <div class="typing-result__legend f faic fjce g12">
                    <span><i class="typing-legend typing-legend--wpm" /> WPM</span>
                    <span><i class="typing-legend typing-legend--raw" /> Сырая</span>
                </div>
            </div>

            <AppDataTable
                class="typing-history__table-wrap"
                :columns="historyColumns"
                :rows="historyRows"
                row-key="id"
                mobile-summary-key="dateLabel"
            >
                <template #header="{ column }">
                    <AppCheckbox
                        v-if="column.key === 'selection'"
                        :model-value="selection.isAllSelected.value"
                        id="typing-history-select-all"
                        :disabled="historyRows.length === 0"
                        aria-label="Выбрать все результаты"
                        @update:model-value="selection.toggleSelectAll(historyRows)"
                        @click.stop
                    />
                    <span v-else>{{ column.label }}</span>
                </template>
                <template #cell-selection="{ row }">
                    <AppCheckbox
                        :model-value="selection.isSelected(row)"
                        :id="`typing-history-row-${row.id}`"
                        :aria-label="`Выбрать результат от ${row.dateLabel}`"
                        @update:model-value="selection.toggleSelect(row)"
                    />
                </template>
                <template #cell-wpm="{ row }">
                    <strong>{{ Math.round(row.wpm) }}</strong>
                </template>
                <template #cell-accuracy="{ row }">
                    {{ Math.round(row.accuracy) }}%
                </template>
                <template #cell-actions="{ row }">
                    <AppButton
                        type="button"
                        variant="danger"
                        icon-only
                        class="typing-history__delete"
                        title="Удалить результат"
                        aria-label="Удалить результат"
                        hint-u="Удалить результат"
                        @click="emit('remove-row', row)"
                    >
                        <AppIcon name="trash" size="16" color="var(--white)" />
                    </AppButton>
                </template>
            </AppDataTable>
        </template>

        <div v-else class="typing-records__empty f fdc faic fjcc g12">
            <p>
                Пока нет рекордов. Начните первую разминку — результат сразу появится здесь.
            </p>
            <AppButton type="button" variant="primary" @click="emit('back')">
                Начать печатать
            </AppButton>
        </div>
    </section>
</template>

<style scoped src="./TypingRecordsPanel-scoped.css"></style>