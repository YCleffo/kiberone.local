<script setup>
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppNumberInput from '@/shared/ui/forms/fields/AppNumberInput.vue'
import AppActionSelect from '@/shared/ui/forms/choices/AppActionSelect.vue'
import AppMobileListItem from '@/shared/ui/navigation/lists/AppMobileListItem.vue'
import AttendanceStatusControls from './AttendanceStatusControls.vue'

const props = defineProps({
    mode: { type: String, required: true }, // 'desktop' or 'mobile'
    student: { type: Object, required: true },
    index: { type: Number, required: true },
    attendanceValue: { type: Object, required: true },
    isSelected: { type: Boolean, default: false },
    timeColumn: { type: Boolean, default: false },
    symbolColumn: { type: Boolean, default: false },
    speedColumn: { type: Boolean, default: false },
    accuracyColumn: { type: Boolean, default: false },
    wordColumn: { type: Boolean, default: false },
    trainerColumn: { type: Boolean, default: false },
    hoveredColumn: { type: Number, default: null },
    options: { type: Array, default: () => [] },
    isRecordBroken: { type: Function, required: true },
    safeGetRecord: { type: Function, required: true },
    hasAnyRecordBroken: { type: Boolean, default: false },
    isOpen: { type: Boolean, default: false } // mobile only
})

const emit = defineEmits([
    'toggle-student-selection',
    'open-view-student',
    'open-edit-student',
    'attendance-change',
    'update-item',
    'set-focus',
    'handle-time-blur',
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
                <span
                    v-if="hasAnyRecordBroken"
                    class="student-record-broken-star"
                    title="Побит рекорд! ★"
                    >★</span
                >
            </span>
            <span
                v-if="auditCaption(attendanceValue)"
                class="attendance-audit-caption"
                :title="`Последнее изменение: ${auditCaption(attendanceValue)}`"
            >
                {{ auditCaption(attendanceValue) }}
            </span>
            <AppButton
                class="edit-student-btn"
                @click.stop="emit('open-edit-student', student)"
                title="Редактировать"
            >
                <AppIcon name="edit" size="14" />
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
        <div
            class="table__grid__cell attendance-typing-cell"
            :class="{ highlight: hoveredColumn === 4 }"
            @mouseover="emit('set-hovered-column', 4)"
            @mouseleave="emit('clear-hovered-column')"
            v-if="timeColumn"
        >
            <AppNumberInput
                :model-value="String(attendanceValue.typing_time)"
                @update:modelValue="(val) => updateItemValue('typing_time', val)"
                :maxlength="20"
                :data-row="index"
                :data-column="1"
                @focus="setFocus(1)"
                @blur="emit('handle-time-blur', index)"
                placeholder="Время печати"
            />
            <span
                v-if="attendanceValue.selected_trainer && trainerColumn"
                class="record"
                :class="{ 'record-broken': isRecordBroken(index, 'typing_time') }"
            >
                Рекорд:
                {{
                    safeGetRecord(
                        attendanceValue.user_id,
                        attendanceValue.selected_trainer,
                        'typing_time'
                    )
                }}
                <span v-if="isRecordBroken(index, 'typing_time')" class="record-broken-badge"
                    >★</span
                >
            </span>
        </div>
        <div
            class="table__grid__cell attendance-typing-cell"
            :class="{ highlight: hoveredColumn === 5 }"
            @mouseover="emit('set-hovered-column', 5)"
            @mouseleave="emit('clear-hovered-column')"
            v-if="symbolColumn"
        >
            <AppNumberInput
                :model-value="String(attendanceValue.typing_typed)"
                @update:modelValue="(val) => updateItemValue('typing_typed', val)"
                :maxlength="20"
                :data-row="index"
                :data-column="2"
                @focus="setFocus(2)"
                placeholder="Набрано символов"
            />
            <span
                v-if="attendanceValue.selected_trainer && trainerColumn"
                class="record"
                :class="{ 'record-broken': isRecordBroken(index, 'typing_typed') }"
            >
                Рекорд:
                {{
                    safeGetRecord(
                        attendanceValue.user_id,
                        attendanceValue.selected_trainer,
                        'typing_typed'
                    )
                }}
                <span v-if="isRecordBroken(index, 'typing_typed')" class="record-broken-badge"
                    >★</span
                >
            </span>
        </div>
        <div
            class="table__grid__cell attendance-typing-cell"
            :class="{ highlight: hoveredColumn === 7 }"
            @mouseover="emit('set-hovered-column', 7)"
            @mouseleave="emit('clear-hovered-column')"
            v-if="speedColumn"
        >
            <AppNumberInput
                :model-value="String(attendanceValue.typing_speed)"
                @update:modelValue="(val) => updateItemValue('typing_speed', val)"
                :maxlength="20"
                :data-row="index"
                :data-column="3"
                @focus="setFocus(3)"
                placeholder="Скорость"
            />
            <span
                v-if="attendanceValue.selected_trainer && trainerColumn"
                class="record"
                :class="{ 'record-broken': isRecordBroken(index, 'typing_speed') }"
            >
                Рекорд:
                {{
                    safeGetRecord(
                        attendanceValue.user_id,
                        attendanceValue.selected_trainer,
                        'typing_speed'
                    )
                }}
                <span v-if="isRecordBroken(index, 'typing_speed')" class="record-broken-badge"
                    >★</span
                >
            </span>
        </div>
        <div
            class="table__grid__cell attendance-typing-cell"
            :class="{ highlight: hoveredColumn === 8 }"
            @mouseover="emit('set-hovered-column', 8)"
            @mouseleave="emit('clear-hovered-column')"
            v-if="accuracyColumn"
        >
            <AppNumberInput
                :model-value="String(attendanceValue.typing_accuracy)"
                @update:modelValue="(val) => updateItemValue('typing_accuracy', val)"
                :maxlength="20"
                :data-row="index"
                :data-column="4"
                @focus="setFocus(4)"
                placeholder="Точность"
            />
            <span
                v-if="attendanceValue.selected_trainer && trainerColumn"
                class="record"
                :class="{ 'record-broken': isRecordBroken(index, 'typing_accuracy') }"
            >
                Рекорд:
                {{
                    safeGetRecord(
                        attendanceValue.user_id,
                        attendanceValue.selected_trainer,
                        'typing_accuracy'
                    )
                }}
                <span v-if="isRecordBroken(index, 'typing_accuracy')" class="record-broken-badge"
                    >★</span
                >
            </span>
        </div>
        <div
            class="table__grid__cell attendance-typing-cell"
            :class="{ highlight: hoveredColumn === 6 }"
            @mouseover="emit('set-hovered-column', 6)"
            @mouseleave="emit('clear-hovered-column')"
            v-if="wordColumn"
        >
            <AppNumberInput
                :model-value="String(attendanceValue.typed_word)"
                @update:modelValue="(val) => updateItemValue('typed_word', val)"
                :maxlength="20"
                :data-row="index"
                :data-column="5"
                @focus="setFocus(5)"
                placeholder="Набрано слов"
            />
            <span
                v-if="attendanceValue.selected_trainer && trainerColumn"
                class="record"
                :class="{ 'record-broken': isRecordBroken(index, 'typed_word') }"
            >
                Рекорд:
                {{
                    safeGetRecord(
                        attendanceValue.user_id,
                        attendanceValue.selected_trainer,
                        'typed_word'
                    )
                }}
                <span v-if="isRecordBroken(index, 'typed_word')" class="record-broken-badge"
                    >★</span
                >
            </span>
        </div>
        <div
            class="table__grid__cell attendance-trainer-cell"
            :class="{ highlight: hoveredColumn === 9 }"
            @mouseover="emit('set-hovered-column', 9)"
            @mouseleave="emit('clear-hovered-column')"
            v-if="trainerColumn"
        >
            <AppActionSelect
                :model-value="attendanceValue.selected_trainer"
                @update:modelValue="(val) => updateItemValue('selected_trainer', val)"
                :options="options"
                :data-row="index"
                :data-column="6"
                @click="setFocus(6)"
                label="Выберите тренажёр"
                class="attendance-trainer-select"
                dropdown-class="attendance-trainer-dropdown"
                :user-id="attendanceValue?.user_id ?? ''"
            />
        </div>
    </div>

    <AppMobileListItem
        v-else
        :title="student.first_name + ' ' + student.last_name"
        :is-open="isOpen"
        :has-broken-record="hasAnyRecordBroken"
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
            <div class="f fdc fjcsb faics dropdown__menu__iteam w-100 g12">
                <span class="mobile-field-label">Скоропечатание</span>
                <div class="f fdc g6 w-100">
                    <AppActionSelect
                        :model-value="attendanceValue.selected_trainer"
                        :options="options"
                        label="Выберите тренажёр"
                        class="white__select attendance-trainer-select"
                        dropdown-class="attendance-trainer-dropdown"
                        @update:modelValue="(val) => updateItemValue('selected_trainer', val)"
                        :user-id="attendanceValue?.user_id ?? ''"
                    />

                    <template v-if="attendanceValue.selected_trainer">
                        <div class="f g12 faic w-100">
                            <AppNumberInput
                                :model-value="String(attendanceValue.typing_time)"
                                @update:modelValue="(val) => updateItemValue('typing_time', val)"
                                :maxlength="20"
                                :data-row="index"
                                inputmode="decimal"
                                pattern="[0-9.]*"
                                :data-column="2"
                                @blur="emit('handle-time-blur', index)"
                                placeholder="Время печати"
                                class="white__input"
                            />
                            <span
                                class="record text-right"
                                :class="{ 'record-broken': isRecordBroken(index, 'typing_time') }"
                                >Время:
                                {{
                                    safeGetRecord(
                                        attendanceValue.user_id,
                                        attendanceValue.selected_trainer,
                                        'typing_time'
                                    )
                                }}</span
                            >
                        </div>
                        <div class="f g12 faic w-100">
                            <AppNumberInput
                                :model-value="String(attendanceValue.typing_typed)"
                                @update:modelValue="(val) => updateItemValue('typing_typed', val)"
                                :maxlength="20"
                                :data-row="index"
                                inputmode="decimal"
                                pattern="[0-9.]*"
                                :data-column="3"
                                placeholder="Набрано символов"
                                class="white__input"
                            />
                            <span
                                class="record text-right"
                                :class="{ 'record-broken': isRecordBroken(index, 'typing_typed') }"
                                >Символов:
                                {{
                                    safeGetRecord(
                                        attendanceValue.user_id,
                                        attendanceValue.selected_trainer,
                                        'typing_typed'
                                    )
                                }}</span
                            >
                        </div>
                        <div class="f g12 faic w-100">
                            <AppNumberInput
                                :model-value="String(attendanceValue.typing_speed)"
                                @update:modelValue="(val) => updateItemValue('typing_speed', val)"
                                :maxlength="20"
                                :data-row="index"
                                inputmode="decimal"
                                pattern="[0-9.]*"
                                :data-column="4"
                                placeholder="Скорость"
                                class="white__input"
                            />
                            <span
                                class="record text-right"
                                :class="{ 'record-broken': isRecordBroken(index, 'typing_speed') }"
                                >Скорость:
                                {{
                                    safeGetRecord(
                                        attendanceValue.user_id,
                                        attendanceValue.selected_trainer,
                                        'typing_speed'
                                    )
                                }}</span
                            >
                        </div>
                        <div class="f g12 faic w-100">
                            <AppNumberInput
                                :model-value="String(attendanceValue.typing_accuracy)"
                                @update:modelValue="
                                    (val) => updateItemValue('typing_accuracy', val)
                                "
                                :maxlength="20"
                                :data-row="index"
                                inputmode="decimal"
                                pattern="[0-9.]*"
                                :data-column="5"
                                placeholder="Точность"
                                class="white__input"
                            />
                            <span
                                class="record text-right"
                                :class="{
                                    'record-broken': isRecordBroken(index, 'typing_accuracy')
                                }"
                                >Точность:
                                {{
                                    safeGetRecord(
                                        attendanceValue.user_id,
                                        attendanceValue.selected_trainer,
                                        'typing_accuracy'
                                    )
                                }}</span
                            >
                        </div>
                        <div class="f g12 faic w-100">
                            <AppNumberInput
                                :model-value="String(attendanceValue.typed_word)"
                                @update:modelValue="(val) => updateItemValue('typed_word', val)"
                                :maxlength="20"
                                :data-row="index"
                                inputmode="decimal"
                                pattern="[0-9.]*"
                                :data-column="6"
                                placeholder="Набрано слов"
                                class="white__input"
                            />
                            <span
                                class="record text-right"
                                :class="{ 'record-broken': isRecordBroken(index, 'typed_word') }"
                                >Слов:
                                {{
                                    safeGetRecord(
                                        attendanceValue.user_id,
                                        attendanceValue.selected_trainer,
                                        'typed_word'
                                    )
                                }}</span
                            >
                        </div>
                    </template>

                    <div class="f g12 w-100">
                        <AppButton
                            variant="primary"
                            class="f-s-16 h-55 w-100 f-sh"
                            @click="emit('open-view-student', student)"
                            >ИНФОРМАЦИЯ</AppButton
                        >
                        <AppButton
                            variant="danger"
                            class="f-s-16 h-55 w-100 f-sh"
                            @click="emit('open-edit-student', student)"
                            >РЕДАКТИРОВАТЬ</AppButton
                        >
                    </div>
                </div>
            </div>
        </div>
    </AppMobileListItem>
</template>
