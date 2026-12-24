<script setup>
import { computed } from 'vue'
import AppRadioGroup from '@/shared/ui/forms/choices/AppRadioGroup.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { ATTENDANCE_STATUS, isAbsentStatus, isPresentStatus } from '@/shared/lib/attendanceStatus.js'

const props = defineProps({
    studentId: {
        type: [String, Number],
        required: true
    },
    attendance: {
        type: Object,
        default: null
    },
    variant: {
        type: String,
        default: 'desktop',
        validator: (v) => ['desktop', 'mobile'].includes(v)
    }
})

const emit = defineEmits(['change'])

const isPresent = () => {
    if (!props.attendance) return false
    if (props.attendance.status !== undefined && props.attendance.status !== null) {
        return isPresentStatus(props.attendance.status)
    }
    return Number(props.attendance.present) === 1
}

const isAbsent = () => {
    if (!props.attendance) return false
    if (props.attendance.status !== undefined && props.attendance.status !== null) {
        return isAbsentStatus(props.attendance.status)
    }
    return Number(props.attendance.absent) === 1
}

const statusValue = computed(() => (isPresent() ? ATTENDANCE_STATUS.PRESENT : isAbsent() ? ATTENDANCE_STATUS.ABSENT : ''))

const statusOptions = computed(() => [
    {
        value: ATTENDANCE_STATUS.PRESENT,
        label: 'Да',
        id: `attendance-present-${props.studentId}`,
        ariaLabel: 'Ученик присутствует'
    },
    {
        value: ATTENDANCE_STATUS.ABSENT,
        label: 'Нет',
        id: `attendance-absent-${props.studentId}`,
        ariaLabel: 'Ученик отсутствует'
    }
])

const handleChange = (val) => {
    emit('change', val === ATTENDANCE_STATUS.PRESENT)
}
</script>

<template>
    <div v-if="variant === 'mobile'" class="f faic g6 fjce attendance-quick-actions">
        <AppButton
            type="button"
            variant="secondary"
            size="sm"
            icon-only
            class="quick-btn-present"
            :class="{ active: isPresent() }"
            aria-label="Ученик присутствует"
            @click.stop="handleChange(ATTENDANCE_STATUS.PRESENT)"
        >
            <AppIcon name="check" size="18" color="var(--status-success)" />
        </AppButton>
        <AppButton
            type="button"
            variant="secondary"
            size="sm"
            icon-only
            class="quick-btn-absent"
            :class="{ active: isAbsent() }"
            aria-label="Ученик отсутствует"
            @click.stop="handleChange(ATTENDANCE_STATUS.ABSENT)"
        >
            <AppIcon name="cross" size="16" color="var(--status-danger)" />
        </AppButton>
    </div>
    <div v-else class="f g6 w-100">
        <AppRadioGroup
            :model-value="statusValue"
            :options="statusOptions"
            :name="`attendance_${studentId}`"
            gap-class="g6"
            input-class="attendance-status-radio"
            class="w-100 attendance-status-radio-group"
            @update:model-value="handleChange"
        >
            <template #option="{ option, selected }">
                <span class="f faic fjcc g6">
                    {{ option.label }}
                    <AppIcon v-if="selected" name="check" size="14" />
                </span>
            </template>
        </AppRadioGroup>
    </div>
</template>

<style scoped>
.attendance-status-radio-group {
    flex-wrap: nowrap;
}

.attendance-status-radio-group :deep(.btn-radio) {
    width: auto;
    min-width: 0;
    flex: 1 1 0;
}

.attendance-status-radio-group :deep(.option-content) {
    width: 100%;
    justify-content: center;
}

.attendance-status-radio {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
}
</style>
