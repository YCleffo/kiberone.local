<script setup>
import { computed, ref } from 'vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'

const props = defineProps({
    columns: { type: Array, default: () => [] },
    rows: { type: Array, default: () => [] },
    rowKey: { type: [String, Function], default: 'key' }
})

const sortKey = ref('')
const sortDirection = ref('asc')
const collator = new Intl.Collator('ru-RU', { numeric: true, sensitivity: 'base' })

const getCellValue = (row, column) => {
    if (column.value) return column.value(row)
    return row?.[column.key] ?? '—'
}

const getSortValue = (row, column) => {
    if (column.sortValue) return column.sortValue(row)
    if (column.value) return column.value(row)
    return row?.[column.key] ?? ''
}

const sortedRows = computed(() => {
    const rows = [...(props.rows || [])]
    if (!sortKey.value) return rows
    const column = props.columns.find((item) => item.key === sortKey.value)
    if (!column) return rows
    const direction = sortDirection.value === 'desc' ? -1 : 1
    return rows.sort((a, b) => {
        const left = getSortValue(a, column)
        const right = getSortValue(b, column)
        if (typeof left === 'number' && typeof right === 'number') {
            return (left - right) * direction
        }
        const numericLeft = typeof left === 'string' && /^-?\d+(?:[.,]\d+)?$/.test(left)
        const numericRight = typeof right === 'string' && /^-?\d+(?:[.,]\d+)?$/.test(right)
        if (numericLeft && numericRight) {
            return (Number(left.replace(',', '.')) - Number(right.replace(',', '.'))) * direction
        }
        return collator.compare(String(left ?? ''), String(right ?? '')) * direction
    })
})

const tableColumns = computed(() =>
    props.columns.map((column) => {
        const sortable = column.sortable !== false
        const active = sortKey.value === column.key
        return {
            ...column,
            sortable,
            format: (row) => getCellValue(row, column),
            headerClass: [
                column.headerClass,
                {
                    'is-sortable': sortable,
                    'is-active': active
                }
            ],
            ariaSort: active ? (sortDirection.value === 'asc' ? 'ascending' : 'descending') : 'none'
        }
    })
)

const toggleSort = (column) => {
    if (column?.sortable === false) return
    if (sortKey.value === column.key) {
        sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc'
        return
    }
    sortKey.value = column.key
    sortDirection.value = 'asc'
}

const getRowKey = (row, index) => {
    if (typeof props.rowKey === 'function') return props.rowKey(row, index)
    return row?.[props.rowKey] ?? index
}
</script>

<template>
    <div class="report-table-wrap scrollbar scrollbar--dark">
        <AppDataTable
            class="report-table"
            :columns="tableColumns"
            :rows="sortedRows"
            :row-key="getRowKey"
            @header-click="toggleSort"
        >
            <template #header="{ column }">
                <span>{{ column.label }}</span>
                <span
                    v-if="column.sortable !== false"
                    class="report-sort-mark"
                    aria-hidden="true"
                >
                    {{
                        sortKey === column.key ? (sortDirection === 'asc' ? '▲' : '▼') : '↕'
                    }}
                </span>
            </template>
        </AppDataTable>
    </div>
</template>

<style scoped>
.report-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.report-table {
    width: 100%;
    min-width: 520px;
    color: var(--blue__white);
    font-size: 12.5px;
}

.report-table :deep(.app-data-table__row) {
    min-height: 38px;
}

.report-table :deep(.app-data-table__cell) {
    padding: var(--padding-8) var(--padding-10);
    text-align: left;
    vertical-align: middle;
    white-space: nowrap;
    box-shadow: inset 0 -1px 0 var(--divider-color);
}

.report-table :deep(.app-data-table__cell--head) {
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: var(--blue__white-mutted-6);
    box-shadow: inset 0 -1px 0 var(--divider-color);
    user-select: none;
}

.report-table :deep(.app-data-table__cell.is-sortable) {
    cursor: pointer;
    transition: color var(--app-transition-speed) var(--motion-ease-standard);
}

.report-table :deep(.app-data-table__cell.is-sortable:hover),
.report-table :deep(.app-data-table__cell.is-active) {
    color: var(--blue__white);
}

.report-table :deep(.app-data-table__row:last-child .app-data-table__cell) {
    box-shadow: none;
}

.report-sort-mark {
    display: inline-block;
    margin-left: 4px;
    font-size: 8px;
    line-height: 1;
    opacity: 0.45;
}

.report-table :deep(.app-data-table__cell.is-active) .report-sort-mark {
    opacity: 1;
}

@media (max-width: 768px) {
    .report-table-wrap {
        overflow: visible;
    }

    .report-table {
        min-width: 0;
        font-size: 12px;
    }

    .report-table :deep(.app-data-table__row--head) {
        display: none;
    }

    .report-table :deep(.app-data-table__row) {
        display: block;
        min-width: 0;
        min-height: 0;
        padding: var(--padding-6) 0;
        box-shadow: inset 0 -1px 0 var(--divider-color);
    }

    .report-table :deep(.app-data-table__row:last-child) {
        box-shadow: none;
    }

    .report-table :deep(.app-data-table__cell) {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: var(--padding-3) 0;
        box-shadow: none;
        text-align: right;
        overflow-wrap: anywhere;
        white-space: normal;
    }

    .report-table :deep(.app-data-table__cell::before) {
        content: attr(data-label);
        flex: 0 0 auto;
        max-width: 45%;
        text-align: left;
        font-size: 9.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: var(--blue__white-mutted-6);
    }

    .report-table :deep(.app-data-table__row .app-data-table__cell:first-child) {
        padding-top: var(--padding-4);
        font-weight: 700;
        color: var(--blue__white);
    }
}

@media (prefers-reduced-motion: reduce) {
    .report-table :deep(.app-data-table__cell.is-sortable) {
        transition: none;
    }
}
</style>
