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
    selectionMode: Boolean,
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
        class="attendance-student-line"
        :title="student.first_name + ' ' + student.last_name"
        :is-open="isOpen"
        @toggle="emit('toggle-dropdown', student.id, $event)"
    >
        <template #header-actions>
            <div class="attendance-line-controls f faic g8">
                <AppCheckbox
                    v-if="selectionMode"
                    :model-value="isSelected"
                    :id="`attendance-mobile-student-${student.id}`"
                    class="attendance-selection-check attendance-selection-check--mobile if-center"
                    :aria-label="`Выбрать ученика ${student.first_name} ${student.last_name}`"
                    @update:model-value="emit('toggle-student-selection', student)"
                    @click.stop
                />
                <AttendanceStatusControls
                    variant="mobile"
                    :attendance="attendanceValue"
                    @change="(val) => emit('attendance-change', { index, isPresent: val })"
                />
            </div>
        </template>
        <div class="attendance-mobile-details f faic fjcsb g8 w-100">
            <AppNumberInput
                class="attendance-cyberon-input"
                :model-value="String(attendanceValue.cyberon ?? '')"
                :aria-label="'Кибероны · ' + student.first_name + ' ' + student.last_name"
                hint-u="Кибероны"
                :maxlength="20"
                :data-row="index"
                :data-column="0"
                inputmode="numeric"
                placeholder="Кибероны"
                @update:model-value="updateItemValue('cyberon', $event)"
            />
            <div class="attendance-mobile-actions f faic fjce g6">
                <AppButton
                    type="button"
                    variant="primary"
                    icon-only
                    title="Информация"
                    aria-label="Информация"
                    hint-u="Информация"
                    @click="emit('open-view-student', student)"
                >
                    <AppIcon name="eye" size="22" color="currentColor" />
                </AppButton>
                <AppButton
                    v-if="canGenerateLoginLink"
                    type="button"
                    variant="primary"
                    icon-only
                    title="Ссылка входа"
                    aria-label="Ссылка входа"
                    hint-u="Ссылка входа"
                    @click="emit('generate-login-link', student)"
                >
                    <AppIcon name="link" size="22" color="currentColor" />
                </AppButton>
                <AppButton
                    type="button"
                    variant="secondary"
                    icon-only
                    title="Редактировать"
                    aria-label="Редактировать"
                    hint-u="Редактировать"
                    @click="emit('open-edit-student', student)"
                >
                    <AppIcon name="edit" size="22" color="currentColor" />
                </AppButton>
                <AppButton
                    v-if="attendanceValue?.id"
                    type="button"
                    variant="secondary"
                    icon-only
                    title="Удалить отметку посещаемости"
                    aria-label="Удалить отметку посещаемости"
                    hint-u="Удалить отметку посещаемости"
                    @click.stop="
                        emit('delete-attendance', { student, attendance: attendanceValue })
                    "
                >
                    <AppIcon name="trash" size="22" color="currentColor" />
                </AppButton>
            </div>
        </div>
    </AppMobileListItem>
</template>

<style scoped>
.attendance-student-line :deep(.dropdown__button) {
    gap: var(--gap-8);
}

.attendance-student-line :deep(.dropdown__open .dropdown-student-name) {
    white-space: normal;
    overflow-wrap: anywhere;
}

.attendance-line-controls {
    flex-shrink: 0;
}

.attendance-mobile-details {
    --attendance-action-size: var(--control-height-medium);
    --icon-button-size: var(--attendance-action-size);
}

.attendance-mobile-actions {
    flex-shrink: 0;
    margin-left: auto;
}

.attendance-mobile-details :deep(.app-number-input-area) {
    flex: 1 1 0;
    max-width: 180px;
}

.attendance-mobile-details :deep(.app-number-input) {
    --number-control-height: var(--attendance-action-size);
}

.attendance-mobile-details :deep(.app-number-input .input.attendance-cyberon-input) {
    font-size: var(--font-size-16);
    text-align: center;
    padding-inline: var(--padding-4);
}

.attendance-mobile-details :deep(.attendance-cyberon-input::placeholder) {
    font-size: var(--font-size-13);
}

@container page (max-width: 380px) {
    .attendance-student-line :deep(.dropdown__button) {
        padding-inline: var(--padding-6) !important;
        gap: var(--gap-6);
    }

    .attendance-mobile-details {
        --attendance-action-size: var(--control-height-small);
    }
}

@container page (max-width: 340px) {
    .attendance-mobile-details {
        --attendance-action-size: 36px;
    }

    .attendance-mobile-details :deep(.attendance-cyberon-input::placeholder) {
        font-size: var(--font-size-12);
    }
}
</style>
