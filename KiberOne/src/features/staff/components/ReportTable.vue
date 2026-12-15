<script setup>
import { computed, ref } from 'vue'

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
        <table class="report-table">
            <thead>
                <tr>
                    <th
                        v-for="column in columns"
                        :key="column.key"
                        scope="col"
                        :class="{
                            'is-sortable': column.sortable !== false,
                            'is-active': sortKey === column.key
                        }"
                        :aria-sort="
                            sortKey === column.key
                                ? sortDirection === 'asc'
                                    ? 'ascending'
                                    : 'descending'
                                : 'none'
                        "
                        @click="toggleSort(column)"
                    >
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
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(row, index) in sortedRows" :key="getRowKey(row, index)">
                    <td v-for="column in columns" :key="column.key" :data-label="column.label">
                        {{ getCellValue(row, column) }}
                    </td>
                </tr>
            </tbody>
        </table>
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
    border-collapse: collapse;
    color: var(--blue__white);
    font-size: 12.5px;
}

.report-table th,
.report-table td {
    padding: 8px 10px;
    text-align: left;
    vertical-align: middle;
}

.report-table th {
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: var(--blue__white-mutted-6);
    box-shadow: inset 0 -1px 0 var(--divider-color);
    white-space: nowrap;
    user-select: none;
}

.report-table th.is-sortable {
    cursor: pointer;
    transition: color var(--app-transition-speed) var(--motion-ease-standard);
}

.report-table th.is-sortable:hover,
.report-table th.is-active {
    color: var(--blue__white);
}

.report-sort-mark {
    display: inline-block;
    margin-left: 4px;
    font-size: 8px;
    line-height: 1;
    opacity: 0.45;
}

.report-table th.is-active .report-sort-mark {
    opacity: 1;
}

.report-table td {
    box-shadow: inset 0 -1px 0 var(--divider-color);
}

.report-table tbody tr:last-child td {
    box-shadow: none;
}

@media (max-width: 640px) {
    .report-table-wrap {
        overflow: visible;
    }

    .report-table {
        min-width: 0;
        font-size: 12px;
    }

    .report-table thead {
        display: none;
    }

    .report-table,
    .report-table tbody,
    .report-table tr,
    .report-table td {
        display: block;
        width: 100%;
    }

    .report-table tr {
        padding: 6px 0;
        box-shadow: inset 0 -1px 0 var(--divider-color);
    }

    .report-table tbody tr:last-child {
        box-shadow: none;
    }

    .report-table td {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 3px 0;
        box-shadow: none;
        text-align: right;
        overflow-wrap: anywhere;
    }

    .report-table td::before {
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

    .report-table td:first-child {
        padding-top: 4px;
        font-weight: 700;
        color: var(--blue__white);
    }
}

@media (prefers-reduced-motion: reduce) {
    .report-table th.is-sortable {
        transition: none;
    }
}
</style>
