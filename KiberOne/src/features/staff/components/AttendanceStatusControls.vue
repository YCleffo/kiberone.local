<script setup>
import { computed } from 'vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { ATTENDANCE_STATUS } from '@/shared/lib/attendanceStatus.js'
import { normalizeAttendancePresence } from '@/features/staff/lib/attendanceUtils.js'

const props = defineProps({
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

const statusValue = computed(() =>
    normalizeAttendancePresence(props.attendance).present ? ATTENDANCE_STATUS.PRESENT : ATTENDANCE_STATUS.ABSENT
)

const statusOptions = [
    {
        value: ATTENDANCE_STATUS.PRESENT,
        label: 'Был',
        icon: 'check',
        class: 'quick-btn-present',
        ariaLabel: 'Был'
    },
    {
        value: ATTENDANCE_STATUS.ABSENT,
        label: 'Не был',
        icon: 'close',
        class: 'quick-btn-absent',
        ariaLabel: 'Не был'
    }
]

const handleChange = (value) => {
    if (value !== statusValue.value) emit('change', value === ATTENDANCE_STATUS.PRESENT)
}
</script>

<template>
    <AppTabs
        :model-value="statusValue"
        :items="statusOptions"
        :class="['attendance-status-tabs', { 'attendance-status-tabs--mobile': variant === 'mobile' }]"
        variant="pills"
        size="sm"
        aria-label="Посещаемость"
        @update:model-value="handleChange"
    >
        <template #item="{ item }">
            <AppIcon :name="item.icon" size="22" stroke-width="2" aria-hidden="true" />
        </template>
    </AppTabs>
</template>

<style scoped>
.attendance-status-tabs {
    --attendance-tab-height: var(--control-height-medium);
    width: calc(2 * var(--attendance-tab-height) + 2 * var(--padding-3));
    flex: none;
    margin-inline: auto;
}

.attendance-status-tabs--mobile {
    --attendance-tab-height: calc(var(--control-height-small) - 2 * var(--padding-3));
}

.attendance-status-tabs.app-tabs--pills :deep(.app-tabs__item) {
    padding: 0;
    min-height: var(--attendance-tab-height);
    height: var(--attendance-tab-height);
}

@container page (max-width: 380px) {
    .attendance-status-tabs--mobile {
        --attendance-tab-height: calc(36px - 2 * var(--padding-3));
    }
}
</style>
