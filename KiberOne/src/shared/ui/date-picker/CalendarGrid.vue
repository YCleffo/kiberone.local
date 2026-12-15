<script setup>
import AppTooltip from '@/shared/ui/feedback/messaging/AppTooltip.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'

defineProps({
    dates: {
        type: Array,
        required: true
    },
    localizedDaysOfWeek: {
        type: Array,
        default: () => ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс']
    },
    isSelected: {
        type: Function,
        required: true
    },
    isToday: {
        type: Function,
        required: true
    },
    dayClass: {
        type: Function,
        default: () => ({})
    },
    dayStyle: {
        type: Function,
        default: () => ({})
    },
    dayTooltip: {
        type: Boolean,
        default: false
    }
})

defineEmits(['select', 'mouseenter', 'mouseleave', 'mousemove'])

const dayTooltipText = (dateObj) => {
    const date = dateObj?.date
    if (!(date instanceof Date)) return ''
    return `Перейти к ${date.toLocaleDateString('ru-RU', {
        day: 'numeric',
        month: 'long',
        year: 'numeric'
    })}`
}
</script>

<template>
    <div class="days calendar-grid">
        <div v-for="day in localizedDaysOfWeek" :key="day" class="day weekday">
            {{ day }}
        </div>
        <AppTooltip
            v-for="(dateObj, index) in dates"
            :key="index"
            :text="dayTooltip ? dayTooltipText(dateObj) : ''"
            size="sm"
        >
            <AppButton
                type="button"
                @click="$emit('select', dateObj, index)"
                @mouseenter="$emit('mouseenter', dateObj, $event)"
                @mouseleave="$emit('mouseleave', dateObj, $event)"
                @mousemove="$emit('mousemove', dateObj, $event)"
                :class="[
                    {
                        selected: isSelected(dateObj),
                        today: isToday(dateObj),
                        prev: dateObj.isPrevMonth,
                        next: dateObj.isNextMonth
                    },
                    dayClass(dateObj, index)
                ]"
                :style="dayStyle(dateObj, index)"
                class="day pointer relative"
            >
                <span class="day__cell">
                    <span class="day__number">
                        <slot :date-obj="dateObj" :index="index">
                            {{ dateObj.date.getDate() }}
                        </slot>
                    </span>
                </span>
            </AppButton>
        </AppTooltip>
    </div>
</template>
<style scoped>
.days > .tooltip-container {
    display: block;
    width: 100%;
}

button.day {
    appearance: none;
    border: 0;
    margin: 0;
    padding: 0;
    width: 100%;
    background: var(--transparent);
    color: var(--white);
    font: inherit;
    cursor: pointer;
}
</style>
