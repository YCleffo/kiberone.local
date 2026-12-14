<script setup>
import { computed, ref } from 'vue'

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
    stickyHeader: { type: Boolean, default: true }
})

defineEmits(['header-click', 'row-click'])

const hoveredColumn = ref(-1)
const hoveredRow = ref(-1)

const templateColumns = computed(() => {
    if (props.columnsTemplate) return props.columnsTemplate
    return props.columns.map((column) => column.width || 'minmax(0, 1fr)').join(' ')
})

const getRowKey = (row, index) => {
    if (typeof props.rowKey === 'function') return props.rowKey(row, index)
    return row?.[props.rowKey] ?? index
}

const getRowClass = (row, index) => {
    if (typeof props.rowClass === 'function') return props.rowClass(row, index)
    return props.rowClass
}

const isEmpty = computed(() => props.empty || props.rows.length === 0)
</script>

<template>
    <div class="app-data-table" :class="{ 'app-data-table--sticky': stickyHeader }"
        :style="{ '--data-table-columns': templateColumns }" @mouseleave="hoveredColumn = -1; hoveredRow = -1">
        <div v-if="columns.length > 0" class="app-data-table__row app-data-table__row--head" role="row">
            <div v-for="(column, columnIndex) in columns" :key="column.key || columnIndex"
                class="app-data-table__cell app-data-table__cell--head"
                :class="[
                    column.headerClass,
                    column.align ? `is-align-${column.align}` : '',
                    { 'is-sortable': column.sortable, 'is-col-hover': hoveredColumn === columnIndex }
                ]"
                role="columnheader"
                @click="$emit('header-click', column)"
                @mouseenter="hoveredColumn = columnIndex" @mouseleave="hoveredColumn = -1">
                <slot name="header" :column="column" :index="columnIndex">
                    <slot :name="`header-${column.key}`" :column="column" :index="columnIndex">
                        {{ column.label }}
                    </slot>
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
            <div v-for="(row, rowIndex) in rows" :key="getRowKey(row, rowIndex)" class="app-data-table__row"
                :class="[
                    getRowClass(row, rowIndex),
                    { 'is-clickable': clickableRows, 'is-row-hover': hoveredRow === rowIndex }
                ]" role="row" @click="$emit('row-click', row, rowIndex)"
                @mouseenter="hoveredRow = rowIndex" @mouseleave="hoveredRow = -1">
                <div v-for="(column, columnIndex) in columns" :key="column.key || columnIndex"
                    class="app-data-table__cell"
                    :class="[
                        column.class,
                        column.align ? `is-align-${column.align}` : '',
                        {
                            'is-col-hover': hoveredColumn === columnIndex,
                            'is-crosshair': hoveredColumn === columnIndex && hoveredRow === rowIndex
                        }
                    ]" role="cell" @mouseenter="hoveredColumn = columnIndex"
                    @mouseleave="hoveredColumn = -1">
                    <slot :name="`cell-${column.key}`" :row="row" :value="row?.[column.key]" :index="rowIndex"
                        :column="column">
                        {{ row?.[column.key] }}
                    </slot>
                </div>
            </div>
        </template>

        <slot name="footer" />
    </div>
</template>
