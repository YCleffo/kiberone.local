<script setup>
import { computed } from 'vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppNumberInput from '@/shared/ui/forms/fields/AppNumberInput.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AttendanceStatusControls from './AttendanceStatusControls.vue'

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
    selectionMode: Boolean,
    isAllSelected: {
        type: Boolean,
        default: false
    },
    canGenerateLoginLink: {
        type: Boolean,
        default: false
    },
    sortKey: {
        type: String,
        default: 'name'
    },
    sortDirection: {
        type: String,
        default: 'asc'
    }
})

const emit = defineEmits([
    'open-view-student',
    'open-edit-student',
    'generate-login-link',
    'set-focus',
    'attendance-change',
    'delete-attendance',
    'update:item',
    'toggle-student-selection',
    'toggle-all-selection',
    'paste-error',
    'sort-change'
])

const isStudentSelected = (student) => {
    return props.selectedStudentIds.map(String).includes(String(student.id))
}

const isInactiveStudent = (student) => !student.status || student.status === 'Неактивный'

const allColumns = [
    {
        key: 'selection',
        label: '',
        headerClass: 'table__grid__cell attendance-selection-cell',
        class: 'table__grid__cell attendance-selection-cell'
    },
    {
        key: 'index',
        label: '№',
        headerClass: 'table__grid__cell attendance-index-cell',
        class: (student) => [
            'table__grid__cell attendance-index-cell pointer',
            { non__active: isInactiveStudent(student) }
        ]
    },
    {
        key: 'name',
        label: 'Фамилия Имя',
        headerClass: 'table__grid__cell attendance-name-header',
        sortable: true,
        class: (student) => [
            'table__grid__cell student-name-cell f faic fjcsb',
            { non__active: isInactiveStudent(student) }
        ]
    },
    {
        key: 'presence',
        label: 'Присутствовал',
        headerClass: 'table__grid__cell attendance-status-cell',
        class: 'table__grid__cell attendance-status-cell'
    },
    {
        key: 'cyberon',
        label: 'Кибероны',
        headerClass: 'table__grid__cell fjcc',
        class: 'table__grid__cell attendance-value-cell'
    }
]

const columns = computed(() => props.selectionMode ? allColumns : allColumns.slice(1))

const rowClass = (student) => [
    'table__grid__row',
    { 'row-selected': isStudentSelected(student) }
]

const handleAttendanceChange = (index, isPresent) => {
    emit('attendance-change', { index, isPresent })
}

const updateItemValue = (index, field, value) => {
    emit('update:item', { index, field, value })
}

const setFocus = (row, column) => {
    emit('set-focus', { row, column })
}

const openStudentProfile = (student, event) => {
    const selection = window.getSelection()
    if (
        selection?.rangeCount &&
        !selection.isCollapsed &&
        event?.currentTarget &&
        selection.getRangeAt(0).intersectsNode(event.currentTarget)
    )
        return
    emit('open-view-student', student)
}

const auditCaption = (attendance) => {
    const staffName = attendance?.updated_by_staff_name || attendance?.created_by_staff_name
    const timestamp = attendance?.updated_at || attendance?.created_at
    if (!staffName || !timestamp) return ''
    const parsed = new Date(String(timestamp).replace(' ', 'T'))
    const formatted = Number.isNaN(parsed.getTime())
        ? String(timestamp)
        : parsed.toLocaleString('ru-RU', { dateStyle: 'short', timeStyle: 'short' })
    return `${staffName}, ${formatted}`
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
            emit(
                'paste-error',
                'Вставляемые данные выходят за пределы редактируемых ячеек.'
            )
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
    <AppDataTable
        class="table__grid"
        :class="{ 'attendance-data-table': true, 'has-selection': selectionMode }"
        :columns="columns"
        :rows="filteredStudents"
        row-key="id"
        :columns-template="gridColumns"
        :row-class="rowClass"
        header-row-class="table__grid__row attendance-table-header"
        :style="{
            '--grid-columns': gridColumns,
            '--attendance-table-min-width': `${tableMinWidth}px`
        }"
        @paste.capture="pasteRange"
        @header-click="(column) => column?.sortable && emit('sort-change', column.key)"
    >
        <template #header="{ column }">
            <span class="attendance-header-label">
                {{ column.label }}
                <span
                    v-if="column.sortable && sortKey === column.key"
                    class="app-data-table__sort-mark"
                >
                    {{ sortDirection === 'asc' ? '▲' : '▼' }}
                </span>
            </span>
        </template>
        <template #header-selection>
            <AppCheckbox
                :model-value="isAllSelected"
                id="attendance-select-all"
                class="attendance-selection-check if-center"
                :disabled="filteredStudents.length === 0"
                aria-label="Выбрать всех учеников"
                @update:model-value="emit('toggle-all-selection')"
            />
        </template>

        <template #cell-selection="{ row }">
            <AppCheckbox
                :model-value="isStudentSelected(row)"
                :id="`attendance-student-${row.id}`"
                class="attendance-selection-check if-center"
                :aria-label="`Выбрать ученика ${row.first_name} ${row.last_name}`"
                @update:model-value="emit('toggle-student-selection', row)"
                @click.stop
            />
        </template>

        <template #cell-index="{ row, index }">
            <span class="table__cell-fill f faic fjcc pointer u__s" @click="emit('open-view-student', row)">
                {{ index + 1 }}
            </span>
        </template>

        <template #cell-name="{ row, index }">
            <span class="student-name-text pointer f faic g6" @click="openStudentProfile(row, $event)">
                <AppAvatar :src="row.avatar || ''" :name="row.first_name + ' ' + row.last_name" size="table" aria-hidden="true" />
                {{ row.first_name + ' ' + row.last_name }}
            </span>
            <span
                v-if="auditCaption(attendanceValues[index])"
                class="attendance-audit-caption"
                :title="`Последнее изменение: ${auditCaption(attendanceValues[index])}`"
            >
                {{ auditCaption(attendanceValues[index]) }}
            </span>
            <div class="student-name-actions f faic g6">
                <AppButton
                    v-if="canGenerateLoginLink"
                    type="button"
                    variant="primary"
                    size="sm"
                    icon-only
                    title="Ссылка входа"
                    aria-label="Ссылка входа"
                    hint-u="Ссылка входа"
                    @click.stop="emit('generate-login-link', row)"
                >
                    <AppIcon name="link" size="24" />
                </AppButton>
                <AppButton
                    type="button"
                    variant="primary"
                    size="sm"
                    icon-only
                    title="Редактировать"
                    aria-label="Редактировать"
                    hint-u="Редактировать"
                    @click.stop="emit('open-edit-student', row)"
                >
                    <AppIcon name="edit" size="24" />
                </AppButton>
                <AppButton
                    v-if="attendanceValues[index]?.id"
                    type="button"
                    variant="secondary"
                    size="sm"
                    icon-only
                    class="delete-attendance-btn"
                    title="Удалить отметку посещаемости"
                    aria-label="Удалить отметку посещаемости"
                    hint-u="Удалить отметку посещаемости"
                    @click.stop="
                        emit('delete-attendance', {
                            student: row,
                            attendance: attendanceValues[index]
                        })
                    "
                >
                    <AppIcon name="trash" size="20" />
                </AppButton>
            </div>
        </template>

        <template #cell-presence="{ index }">
            <AttendanceStatusControls
                :attendance="attendanceValues[index]"
                @change="(val) => handleAttendanceChange(index, val)"
            />
        </template>

        <template #cell-cyberon="{ index }">
            <AppNumberInput
                :model-value="String(attendanceValues[index]?.cyberon ?? '')"
                @update:modelValue="(val) => updateItemValue(index, 'cyberon', val)"
                :maxlength="20"
                :data-row="index"
                :data-column="0"
                @focus="setFocus(0)"
                :aria-label="'Кибероны · ' + filteredStudents[index].first_name + ' ' + filteredStudents[index].last_name"
                placeholder="Кибероны"
            />
        </template>
    </AppDataTable>
</template>

<style scoped>
.attendance-header-label {
    display: inline-flex;
    align-items: center;
    gap: var(--gap-4);
}

.table__cell-fill {
    width: 100%;
    height: 100%;
}
</style>
