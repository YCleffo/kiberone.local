<script setup>
import { computed, ref, watch } from 'vue'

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
    stickyHeader: { type: Boolean, default: true }
})

defineEmits(['header-click', 'row-click', 'row-contextmenu'])

const tableRef = ref(null)
let activeTarget = null
let activeRow = null
let activeColIndex = -1

const clearHover = () => {
    if (activeRow) activeRow.classList.remove('is-row-hover')
    if (activeTarget) activeTarget.classList.remove('is-crosshair')
    activeRow = null
    activeTarget = null
    activeColIndex = -1
    if (tableRef.value) delete tableRef.value.dataset.hoverCol
}

const handleMouseOver = (event) => {
    const cell = event.target?.closest?.('.app-data-table__cell')
    if (!cell || !tableRef.value?.contains(cell) || cell === activeTarget) return
    const row = cell.parentElement
    const colIndex = row ? Array.prototype.indexOf.call(row.children, cell) : -1
    if (colIndex < 0) return
    if (activeRow) activeRow.classList.remove('is-row-hover')
    if (activeTarget) activeTarget.classList.remove('is-crosshair')
    activeTarget = cell
    activeRow = row?.classList.contains('app-data-table__row--head') ? null : row
    if (activeRow) activeRow.classList.add('is-row-hover')
    cell.classList.add('is-crosshair')
    if (activeColIndex !== colIndex) {
        activeColIndex = colIndex
        tableRef.value.dataset.hoverCol = String(colIndex)
    }
}

watch(
    () => [props.rows, props.columns],
    () => clearHover()
)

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
</script>

<template>
    <div
        ref="tableRef"
        class="app-data-table scrollbar"
        :class="{ 'app-data-table--sticky': stickyHeader }"
        :style="{
            '--data-table-columns': templateColumns,
            '--data-table-min-width': `${tableMinWidth}px`
        }"
        @mouseover="handleMouseOver"
        @mouseleave="clearHover"
    >
        <div
            v-if="columns.length > 0"
            class="app-data-table__row app-data-table__row--head"
            :class="headerRowClass"
            role="row"
        >
            <div
                v-for="(column, columnIndex) in columns"
                :key="column.key || columnIndex"
                class="app-data-table__cell app-data-table__cell--head"
                :class="[
                    column.headerClass,
                    column.align ? `is-align-${column.align}` : '',
                    {
                        'is-sortable': column.sortable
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
            <div
                v-for="(row, rowIndex) in rows"
                :key="getRowKey(row, rowIndex)"
                class="app-data-table__row"
                :class="[
                    getRowClass(row, rowIndex),
                    { 'is-clickable': clickableRows }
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
                        column.align ? `is-align-${column.align}` : ''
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
            </div>
        </template>

        <slot name="footer" />
    </div>
</template>
