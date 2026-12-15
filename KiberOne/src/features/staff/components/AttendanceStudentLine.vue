<script setup>
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppNumberInput from '@/shared/ui/forms/fields/AppNumberInput.vue'
import AppMobileListItem from '@/shared/ui/navigation/lists/AppMobileListItem.vue'
import AttendanceStatusControls from './AttendanceStatusControls.vue'

const props = defineProps({
    mode: { type: String, required: true }, // 'desktop' or 'mobile'
    student: { type: Object, required: true },
    index: { type: Number, required: true },
    attendanceValue: { type: Object, required: true },
    isSelected: { type: Boolean, default: false },
    hoveredColumn: { type: Number, default: null },
    isOpen: { type: Boolean, default: false } // mobile only
})

const emit = defineEmits([
    'toggle-student-selection',
    'open-view-student',
    'open-edit-student',
    'attendance-change',
    'delete-attendance',
    'update-item',
    'set-focus',
    'set-hovered-column',
    'clear-hovered-column',
    'toggle-dropdown' // mobile only
])

const updateItemValue = (field, value) => emit('update-item', { index: props.index, field, value })
const setFocus = (column) => emit('set-focus', { row: props.index, column })

const openStudentProfile = (event) => {
    const selection = window.getSelection()
    if (
        selection?.rangeCount &&
        !selection.isCollapsed &&
        selection.getRangeAt(0).intersectsNode(event.currentTarget)
    )
        return
    emit('open-view-student', props.student)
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
</script>

<template>
    <div v-if="mode === 'desktop'" class="table__grid__row" :class="{ 'row-selected': isSelected }">
        <div class="table__grid__cell attendance-selection-cell">
            <AppCheckbox
                :model-value="isSelected"
                :id="`attendance-student-${student.id}`"
                class="attendance-selection-check"
                :aria-label="`Выбрать ученика ${student.first_name} ${student.last_name}`"
                stroke-color="var(--attendance-main-color)"
                @update:model-value="emit('toggle-student-selection', student)"
                @click.stop
            />
        </div>
        <div
            class="table__grid__cell pointer"
            @mouseover="emit('set-hovered-column', 0)"
            @mouseleave="emit('clear-hovered-column')"
            @click="openStudentProfile"
            :class="[
                { highlight: hoveredColumn === 0 },
                { non__active: student.status === 'Неактивный' },
                { non__active: !student.status }
            ]"
        >
            {{ index + 1 }}
        </div>
        <div
            class="table__grid__cell student-name-cell"
            @mouseover="emit('set-hovered-column', 1)"
            @mouseleave="emit('clear-hovered-column')"
            :class="[
                { highlight: hoveredColumn === 1 },
                { non__active: student.status === 'Неактивный' },
                { non__active: !student.status }
            ]"
        >
            <span class="student-name-text pointer" @click="openStudentProfile">
                {{ student.first_name + ' ' + student.last_name }}
            </span>
            <span
                v-if="auditCaption(attendanceValue)"
                class="attendance-audit-caption"
                :title="`Последнее изменение: ${auditCaption(attendanceValue)}`"
            >
                {{ auditCaption(attendanceValue) }}
            </span>
            <AppButton
                type="button"
                class="edit-student-btn"
                title="Редактировать"
                aria-label="Редактировать"
                hint-u="Редактировать"
                @click.stop="emit('open-edit-student', student)"
            >
                <AppIcon name="edit" size="14" />
            </AppButton>
            <AppButton
                v-if="attendanceValue?.id"
                type="button"
                variant="danger"
                icon-only
                class="delete-attendance-btn"
                title="Удалить отметку посещаемости"
                aria-label="Удалить отметку посещаемости"
                hint-u="Удалить отметку посещаемости"
                @click.stop="emit('delete-attendance', { student, attendance: attendanceValue })"
            >
                <AppIcon name="trash" size="14" color="var(--white)" />
            </AppButton>
        </div>
        <div
            class="table__grid__cell"
            :class="{ highlight: hoveredColumn === 2 }"
            @mouseover="emit('set-hovered-column', 2)"
            @mouseleave="emit('clear-hovered-column')"
        >
            <AttendanceStatusControls
                :student-id="student.id"
                :attendance="attendanceValue"
                @change="(val) => emit('attendance-change', { index, isPresent: val })"
            />
        </div>
        <div
            class="table__grid__cell attendance-value-cell"
            :class="{ highlight: hoveredColumn === 3 }"
            @mouseover="emit('set-hovered-column', 3)"
            @mouseleave="emit('clear-hovered-column')"
        >
            <AppNumberInput
                :model-value="String(attendanceValue.cyberon)"
                @update:modelValue="(val) => updateItemValue('cyberon', Number(val))"
                :maxlength="20"
                :data-row="index"
                :data-column="0"
                @focus="setFocus(0)"
                placeholder="Введите значение"
            />
        </div>
    </div>

    <AppMobileListItem
        v-else
        :title="student.first_name + ' ' + student.last_name"
        :is-open="isOpen"
        @toggle="emit('toggle-dropdown', student.id, $event)"
    >
        <template #header-actions>
            <AppCheckbox
                :model-value="isSelected"
                :id="`attendance-mobile-student-${student.id}`"
                class="attendance-selection-check attendance-selection-check--mobile"
                :aria-label="`Выбрать ученика ${student.first_name} ${student.last_name}`"
                stroke-color="var(--attendance-main-color)"
                @update:model-value="emit('toggle-student-selection', student)"
                @click.stop
            />
            <AttendanceStatusControls
                variant="mobile"
                :student-id="student.id"
                :attendance="attendanceValue"
                @change="(val) => emit('attendance-change', { index, isPresent: val })"
            />
        </template>
        <div class="f fdc g24 dropdown__menu__scroll max-h-550 h-100 w-100 scrollbar">
            <div class="f g6 w-100 dropdown__menu__iteam">
                <div class="f fdc fjcsb faics w-100 g6">
                    <span class="mobile-field-label">Кибероны</span>
                    <AppNumberInput
                        :model-value="String(attendanceValue.cyberon)"
                        @update:modelValue="(val) => updateItemValue('cyberon', Number(val))"
                        :maxlength="20"
                        :data-row="index"
                        inputmode="decimal"
                        pattern="[0-9]*"
                        :data-column="0"
                        placeholder="Введите значение"
                        class="white__input"
                    />
                </div>
            </div>
            <div class="attendance-mobile-actions f faic fjcc g12 w-100">
                <AppButton
                    type="button"
                    variant="primary"
                    icon-only
                    class="attendance-mobile-action-btn"
                    title="Информация"
                    aria-label="Информация"
                    hint-u="Информация"
                    @click="emit('open-view-student', student)"
                >
                    <AppIcon name="eye" size="22" color="var(--white)" />
                </AppButton>
                <AppButton
                    type="button"
                    variant="danger"
                    icon-only
                    class="attendance-mobile-action-btn"
                    title="Редактировать"
                    aria-label="Редактировать"
                    hint-u="Редактировать"
                    @click="emit('open-edit-student', student)"
                >
                    <AppIcon name="edit" size="22" color="var(--white)" />
                </AppButton>
                <AppButton
                    v-if="attendanceValue?.id"
                    type="button"
                    variant="danger"
                    icon-only
                    class="attendance-mobile-action-btn"
                    title="Удалить отметку посещаемости"
                    aria-label="Удалить отметку посещаемости"
                    hint-u="Удалить отметку посещаемости"
                    @click.stop="
                        emit('delete-attendance', { student, attendance: attendanceValue })
                    "
                >
                    <AppIcon name="trash" size="22" color="var(--white)" />
                </AppButton>
            </div>
        </div>
    </AppMobileListItem>
</template>

<style scoped>
.attendance-mobile-actions .btn--icon-only {
    --icon-button-size: 48px;
}
</style>
