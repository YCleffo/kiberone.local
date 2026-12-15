<script setup>
import { ref } from 'vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AttendanceStudentLine from './AttendanceStudentLine.vue'

const props = defineProps({
    filteredStudents: {
        type: Array,
        required: true
    },
    attendanceValues: {
        type: Array,
        required: true
    },
    gridColumns: {
        type: String,
        required: true
    },
    tableMinWidth: {
        type: Number,
        required: true
    },
    selectedStudentIds: {
        type: Array,
        default: () => []
    },
    isAllSelected: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits([
    'open-view-student',
    'open-edit-student',
    'set-focus',
    'attendance-change',
    'delete-attendance',
    'update:item',
    'toggle-student-selection',
    'toggle-all-selection',
    'paste-error'
])

const hoveredColumn = ref(null)

const setHoveredColumn = (columnIndex) => {
    hoveredColumn.value = columnIndex
}

const clearHoveredColumn = () => {
    hoveredColumn.value = null
}

const isStudentSelected = (student) => {
    return props.selectedStudentIds.map(String).includes(String(student.id))
}

const handleAttendanceChange = (index, isPresent) => {
    emit('attendance-change', { index, isPresent })
}

const updateItemValue = (index, field, value) => {
    emit('update:item', { index, field, value })
}

const setFocus = (row, column) => {
    emit('set-focus', { row, column })
}

const pasteRange = (event) => {
    const input = event.target
    if (!input.matches('input[data-row][data-column]') || !event.clipboardData) return

    const clipboard = event.clipboardData.getData('text/plain').replace(/[\r\n]+$/, '')
    if (!/[\t\r\n]/.test(clipboard)) return

    event.preventDefault()
    event.stopPropagation()
    const row = Number(input.dataset.row)
    const columns = [
        ...event.currentTarget.querySelectorAll(`input[data-row="${row}"][data-column]`)
    ].map((field) => Number(field.dataset.column))
    const firstColumn = columns.indexOf(Number(input.dataset.column))
    const rows = clipboard.split(/\r\n|\r|\n/).map((line) => line.split('\t'))
    const edits = []

    for (const [offset, cells] of rows.entries()) {
        const index = row + offset
        if (!props.attendanceValues[index] || cells.length > columns.length - firstColumn) {
            emit('paste-error', 'Вставляемые данные выходят за пределы редактируемых ячеек.')
            return
        }

        for (const cell of cells) {
            const text = cell.trim()
            if (!text) continue
            if (!/^\d+$/.test(text) || Number(text) > 2147483647) {
                emit(
                    'paste-error',
                    'В этой колонке можно вставлять только целые числа. Кибероны должны быть целыми.'
                )
                return
            }
            edits.push({ index, field: 'cyberon', value: Number(text) })
        }
    }

    for (const edit of edits) emit('update:item', edit)
}
</script>

<template>
    <div
        class="table__grid max__height__scroll scrollbar"
        @paste.capture="pasteRange"
        :style="{
            '--grid-columns': gridColumns,
            '--attendance-table-min-width': `${tableMinWidth}px`
        }"
    >
        <div class="table__grid__row attendance-table-header">
            <div class="table__grid__cell attendance-selection-cell">
                <AppCheckbox
                    :model-value="isAllSelected"
                    id="attendance-select-all"
                    class="attendance-selection-check"
                    :disabled="filteredStudents.length === 0"
                    aria-label="Выбрать всех учеников"
                    stroke-color="var(--attendance-main-color)"
                    @update:model-value="emit('toggle-all-selection')"
                />
            </div>
            <div
                class="table__grid__cell"
                :class="{ highlight: hoveredColumn === 0 }"
                @mouseover="setHoveredColumn(0)"
                @mouseleave="clearHoveredColumn"
            >
                №
            </div>
            <div
                class="table__grid__cell"
                :class="{ highlight: hoveredColumn === 1 }"
                @mouseover="setHoveredColumn(1)"
                @mouseleave="clearHoveredColumn"
            >
                Фамилия Имя
            </div>
            <div
                class="table__grid__cell"
                :class="{ highlight: hoveredColumn === 2 }"
                @mouseover="setHoveredColumn(2)"
                @mouseleave="clearHoveredColumn"
            >
                Присутствовал
            </div>
            <div
                class="table__grid__cell"
                :class="{ highlight: hoveredColumn === 3 }"
                @mouseover="setHoveredColumn(3)"
                @mouseleave="clearHoveredColumn"
            >
                Кибероны
            </div>
        </div>
        <AttendanceStudentLine
            v-for="(student, index) in filteredStudents"
            :key="student.id"
            mode="desktop"
            :student="student"
            :index="index"
            :attendance-value="attendanceValues[index]"
            :is-selected="isStudentSelected(student)"
            :hovered-column="hoveredColumn"
            @toggle-student-selection="(val) => emit('toggle-student-selection', val)"
            @open-view-student="(val) => emit('open-view-student', val)"
            @open-edit-student="(val) => emit('open-edit-student', val)"
            @attendance-change="
                (payload) => handleAttendanceChange(payload.index, payload.isPresent)
            "
            @delete-attendance="(payload) => emit('delete-attendance', payload)"
            @update-item="(payload) => updateItemValue(payload.index, payload.field, payload.value)"
            @set-focus="(payload) => setFocus(payload.row, payload.column)"
            @set-hovered-column="setHoveredColumn"
            @clear-hovered-column="clearHoveredColumn"
        />
    </div>
</template>
