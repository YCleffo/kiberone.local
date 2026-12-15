<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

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
        return props.attendance.status === 'present'
    }
    return Number(props.attendance.present) === 1
}

const isAbsent = () => {
    if (!props.attendance) return false
    if (props.attendance.status !== undefined && props.attendance.status !== null) {
        return props.attendance.status === 'absent'
    }
    return Number(props.attendance.absent) === 1
}

const handleChange = (val) => {
    emit('change', val)
}
</script>

<template>
    <div v-if="variant === 'mobile'" class="f faic g6 attendance-quick-actions">
        <AppButton
            class="quick-btn quick-btn-present f faic fjcc"
            :class="{ active: isPresent() }"
            aria-label="Ученик присутствует"
            @click.stop="handleChange(true)"
        >
            <AppIcon name="check" size="18" color="currentColor" />
        </AppButton>
        <AppButton
            class="quick-btn quick-btn-absent f faic fjcc"
            :class="{ active: isAbsent() }"
            aria-label="Ученик отсутствует"
            @click.stop="handleChange(false)"
        >
            <AppIcon name="cross" size="16" color="currentColor" />
        </AppButton>
    </div>
    <div v-else class="f g6 w-100">
        <label class="attendance-status-option attendance-status-option--present f faic fjcc w-100">
            <input
                :id="`attendance-present-${studentId}`"
                type="radio"
                :name="`attendance_${studentId}`"
                :value="1"
                class="attendance-status-radio"
                aria-label="Ученик присутствует"
                :checked="isPresent()"
                @change="handleChange(true)"
            />
            <span class="f faic fjcc g6"
                >Да <AppIcon v-if="isPresent()" name="check" size="14"
            /></span>
        </label>
        <label class="attendance-status-option attendance-status-option--absent f faic fjcc w-100">
            <input
                :id="`attendance-absent-${studentId}`"
                type="radio"
                :name="`attendance_${studentId}`"
                :value="1"
                class="attendance-status-radio"
                aria-label="Ученик отсутствует"
                :checked="isAbsent()"
                @change="handleChange(false)"
            />
            <span class="f faic fjcc g6"
                >Нет <AppIcon v-if="isAbsent()" name="check" size="14"
            /></span>
        </label>
    </div>
</template>

<style scoped>
.attendance-status-radio {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
}
</style>
