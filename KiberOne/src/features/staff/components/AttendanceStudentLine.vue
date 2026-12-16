<script setup>
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppNumberInput from '@/shared/ui/forms/fields/AppNumberInput.vue'
import AppMobileListItem from '@/shared/ui/navigation/lists/AppMobileListItem.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AttendanceStatusControls from './AttendanceStatusControls.vue'

const props = defineProps({
    mode: { type: String, default: 'mobile' },
    student: { type: Object, required: true },
    index: { type: Number, required: true },
    attendanceValue: { type: Object, required: true },
    isSelected: { type: Boolean, default: false },
    isOpen: { type: Boolean, default: false },
    canGenerateLoginLink: { type: Boolean, default: false }
})

const emit = defineEmits([
    'toggle-student-selection',
    'open-view-student',
    'open-edit-student',
    'generate-login-link',
    'attendance-change',
    'delete-attendance',
    'update-item',
    'toggle-dropdown'
])

const updateItemValue = (field, value) => emit('update-item', { index: props.index, field, value })
</script>

<template>
    <AppMobileListItem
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
                    v-if="canGenerateLoginLink"
                    type="button"
                    variant="primary"
                    icon-only
                    class="attendance-mobile-action-btn"
                    title="Ссылка входа"
                    aria-label="Ссылка входа"
                    hint-u="Ссылка входа"
                    @click="emit('generate-login-link', student)"
                >
                    <AppIcon name="link" size="22" color="var(--white)" />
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
