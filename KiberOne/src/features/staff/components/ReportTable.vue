<script setup>
import { computed, ref, useSlots } from 'vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'

const props = defineProps({
    columns: { type: Array, default: () => [] },
    rows: { type: Array, default: () => [] },
    rowKey: { type: [String, Function], default: 'key' }
})

const slots = useSlots()
const forwardedCellSlots = computed(() =>
    Object.keys(slots).filter((name) => name.startsWith('cell-'))
)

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
    <div class="report-table-wrap scrollbar">
        <AppDataTable
            class="report-table"
            :columns="tableColumns"
            :rows="sortedRows"
            :row-key="getRowKey"
            compact
            @header-click="toggleSort"
        >
            <template #header="{ column }">
                <span>{{ column.label }}</span>
                <span
                    v-if="column.sortable !== false"
                    class="app-data-table__sort-mark app-data-table__sort-mark--hint"
                    aria-hidden="true"
                >
                    {{
                        sortKey === column.key ? (sortDirection === 'asc' ? '▲' : '▼') : '↕'
                    }}
                </span>
            </template>
            <template v-for="slotName in forwardedCellSlots" :key="slotName" #[slotName]="slotProps">
                <slot :name="slotName" v-bind="slotProps || {}" />
            </template>
        </AppDataTable>
    </div>
</template>

<style scoped>
.report-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.report-table :deep(.app-data-table__cell.is-active) {
    color: var(--interactive-color);
}

</style>
