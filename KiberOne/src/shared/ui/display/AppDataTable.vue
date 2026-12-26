<script setup>
import { computed, ref, useSlots } from 'vue'
import AppScrollTrack from '@/shared/ui/display/AppScrollTrack.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
    columns: { type: Array, default: () => [] },
    rows: { type: Array, default: () => [] },
    rowKey: { type: [String, Function], default: 'id' },
    columnsTemplate: { type: String, default: '' },
    loading: { type: Boolean, default: false },
    loadingText: { type: String, default: 'Загрузка...' },
    empty: { type: Boolean, default: false },
    emptyTitle: { type: String, default: 'Нет данных' },
    emptyDescription: { type: String, default: '' },
    clickableRows: { type: Boolean, default: false },
    rowClass: { type: [String, Array, Object, Function], default: '' },
    headerRowClass: { type: [String, Array, Object], default: '' },
    stickyHeader: { type: Boolean, default: true },
    compact: { type: Boolean, default: false },
    expandedRowKey: { type: [String, Number], default: null },
    mobileSummaryKey: { type: String, default: '' }
})

defineEmits(['header-click', 'row-click', 'row-contextmenu'])

const DEFAULT_COLUMN_MIN_WIDTH = '120px'

const normalizeMinWidth = (value) => {
    if (typeof value === 'number' && Number.isFinite(value)) return `${value}px`
    const raw = String(value ?? '').trim()
    return raw || DEFAULT_COLUMN_MIN_WIDTH
}

const normalizeColumnWidth = (column) => {
    const width =
        typeof column.width === 'number' ? `${column.width}px` : String(column.width ?? '').trim()
    const minWidth = normalizeMinWidth(column.minWidth ?? column.min_width)
    if (!width) return `minmax(${minWidth}, 1fr)`
    if (/^minmax\(/i.test(width)) {
        return width.replace(/^minmax\(\s*0(?:px)?\s*,/i, `minmax(${minWidth},`)
    }
    if (/^\d+(?:\.\d+)?(?:px|rem|em|%)$/i.test(width)) return width
    return `minmax(${minWidth}, ${width})`
}

const ensureColumnMinimums = (template) =>
    template.replace(/minmax\(\s*0(?:px)?\s*,/gi, `minmax(${DEFAULT_COLUMN_MIN_WIDTH},`)

const templateColumns = computed(() => {
    if (props.columnsTemplate) return ensureColumnMinimums(props.columnsTemplate)
    return props.columns.map((column) => normalizeColumnWidth(column)).join(' ')
})

const splitGridTracks = (template) => {
    const tracks = []
    let depth = 0
    let current = ''
    for (const char of template) {
        if (char === '(') depth++
        if (char === ')') depth--
        if (/\s/.test(char) && depth === 0) {
            if (current) tracks.push(current)
            current = ''
            continue
        }
        current += char
    }
    if (current) tracks.push(current)
    return tracks
}

const getTrackMinWidth = (track) => {
    const minmaxMatch = track.match(/^minmax\(\s*([^,]+),/i)
    const raw = (minmaxMatch ? minmaxMatch[1] : track).trim()
    const pxMatch = raw.match(/^(\d+(?:\.\d+)?)px$/i)
    if (pxMatch) return Number(pxMatch[1])
    const numberMatch = raw.match(/^(\d+(?:\.\d+)?)$/)
    if (numberMatch) return Number(numberMatch[1])
    return Number.parseFloat(DEFAULT_COLUMN_MIN_WIDTH)
}

const tableMinWidth = computed(() => {
    const template = templateColumns.value
    if (!template) return 0
    return splitGridTracks(template).reduce((sum, track) => sum + getTrackMinWidth(track), 0)
})

const getRowKey = (row, index) => {
    if (typeof props.rowKey === 'function') return props.rowKey(row, index)
    return row?.[props.rowKey] ?? index
}

const getRowClass = (row, index) => {
    if (typeof props.rowClass === 'function') return props.rowClass(row, index)
    return props.rowClass
}

const getCellValue = (row, column) => {
    if (typeof column?.format === 'function') return column.format(row, row?.[column.key])
    if (typeof column?.value === 'function') return column.value(row)
    return row?.[column.key]
}

const getCellClass = (row, column) => {
    if (typeof column?.class === 'function') return column.class(row)
    return column?.class
}

const isEmpty = computed(() => props.empty || props.rows.length === 0)
const scrollTarget = ref(null)
const mobileOpenKey = ref(null)
const mobileHeaderOpen = ref(false)
const slots = useSlots()
const hasMobileHeaderControls = computed(() => Boolean(slots.header || props.columns.some((column) => column.sortable || slots[`header-${column.key}`])))
const selectionKeys = ['selected', 'selection', 'select', 'checkbox']
const mobileSummaryColumn = computed(() => props.mobileSummaryKey ||
    props.columns.find((column) => !['id', 'index', 'actions', ...selectionKeys].includes(column.key))?.key || props.columns[0]?.key)

const toggleMobileRow = (key) => {
    mobileOpenKey.value = mobileOpenKey.value === key ? null : key
}
</script>

<template>
    <div class="app-data-table-frame">
        <div
            ref="scrollTarget"
            class="app-data-table scrollbar scrollbar--hidden"
            role="table"
            :class="{
                'app-data-table--sticky': stickyHeader,
                'app-data-table--compact': compact
            }"
            :style="{
                '--data-table-columns': templateColumns,
                '--data-table-min-width': `${tableMinWidth}px`
            }"
        >
            <div
                v-if="!loading && !isEmpty && columns.length > 0"
                class="app-data-table__row app-data-table__row--head"
                :class="[headerRowClass, { 'is-mobile-open': mobileHeaderOpen, 'has-mobile-controls': hasMobileHeaderControls }]"
                role="row"
            >
                <div
                    v-for="(column, columnIndex) in columns"
                    :key="column.key || columnIndex"
                    class="app-data-table__cell app-data-table__cell--head"
                    :class="[
                        column.headerClass,
                        column.align ? `is-align-${column.align}` : '',
                        { 'app-data-table__cell--actions': column.key === 'actions' },
                        {
                            'is-sortable': column.sortable,
                            pointer: column.sortable
                        }
                    ]"
                    role="columnheader"
                    :aria-sort="column.ariaSort"
                    @click="$emit('header-click', column)"
                >
                    <slot
                        v-if="$slots[`header-${column.key}`]"
                        :name="`header-${column.key}`"
                        :column="column"
                        :index="columnIndex"
                    />
                    <slot v-else name="header" :column="column" :index="columnIndex">
                        {{ column.label }}
                    </slot>
                </div>
                <AppButton
                    v-if="hasMobileHeaderControls"
                    variant="ghost"
                    class="app-data-table__mobile-header"
                    :aria-expanded="mobileHeaderOpen"
                    @click="mobileHeaderOpen = !mobileHeaderOpen"
                >
                    <span>{{ columns.some((column) => column.sortable) ? 'Сортировка' : 'Действия' }}</span>
                    <AppIcon name="arrow-down" :size="16" :class="{ 'rotate-180': mobileHeaderOpen }" />
                </AppButton>
            </div>

            <div v-if="loading" class="app-data-table__state">
                <slot name="loading">{{ loadingText }}</slot>
            </div>

            <div v-else-if="isEmpty" class="app-data-table__state">
                <slot name="empty">
                    <strong>{{ emptyTitle }}</strong>
                    <span v-if="emptyDescription">{{ emptyDescription }}</span>
                </slot>
            </div>

            <template v-else>
                <template v-for="(row, rowIndex) in rows" :key="getRowKey(row, rowIndex)">
                <div
                    class="app-data-table__row"
                    :class="[
                        getRowClass(row, rowIndex),
                        { 'is-clickable': clickableRows, pointer: clickableRows, 'is-mobile-open': mobileOpenKey === getRowKey(row, rowIndex) }
                    ]"
                    role="row"
                    @click="$emit('row-click', row, rowIndex, $event)"
                    @contextmenu="$emit('row-contextmenu', row, $event)"
                >
                    <div
                        v-for="(column, columnIndex) in columns"
                        :key="column.key || columnIndex"
                        class="app-data-table__cell"
                        :class="[
                            getCellClass(row, column),
                            column.align ? `is-align-${column.align}` : '',
                            {
                                'app-data-table__cell--actions': column.key === 'actions',
                                'app-data-table__cell--summary': column.key === mobileSummaryColumn,
                                'app-data-table__cell--selection': selectionKeys.includes(column.key)
                            }
                        ]"
                        :data-label="column.label"
                        role="cell"
                    >
                        <slot
                            :name="`cell-${column.key}`"
                            :row="row"
                            :value="getCellValue(row, column)"
                            :index="rowIndex"
                            :column="column"
                        >
                            {{ getCellValue(row, column) }}
                        </slot>
                    </div>
                    <AppButton
                        variant="ghost"
                        size="sm"
                        icon-only
                        class="app-data-table__mobile-toggle"
                        :aria-expanded="mobileOpenKey === getRowKey(row, rowIndex)"
                        :aria-label="mobileOpenKey === getRowKey(row, rowIndex) ? 'Свернуть строку' : 'Развернуть строку'"
                        @click.stop="toggleMobileRow(getRowKey(row, rowIndex))"
                    >
                        <AppIcon name="arrow-down" :size="16" :class="{ 'rotate-180': mobileOpenKey === getRowKey(row, rowIndex) }" />
                    </AppButton>
                </div>
                <div v-if="$slots['row-details'] && expandedRowKey === getRowKey(row, rowIndex)" class="app-data-table__row app-data-table__row--details" role="row">
                    <div class="app-data-table__details" role="cell" :aria-colspan="columns.length">
                        <slot name="row-details" :row="row" :index="rowIndex" />
                    </div>
                </div>
                </template>
            </template>

            <slot name="footer" />
        </div>
        <AppScrollTrack v-if="!loading && !isEmpty" class="app-data-table-track-y" :target="scrollTarget" label="Вертикальная прокрутка таблицы" />
        <AppScrollTrack v-if="!loading && !isEmpty" class="app-data-table-track-x" :target="scrollTarget" axis="horizontal" label="Горизонтальная прокрутка таблицы" />
    </div>
</template>
