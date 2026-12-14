<script setup>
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
    }
})

defineEmits(['select', 'mouseenter', 'mouseleave', 'mousemove'])
</script>

<template>
    <div class="days calendar-grid">
        <div v-for="day in localizedDaysOfWeek" :key="day" class="day weekday">
            {{ day }}
        </div>
        <div v-for="(dateObj, index) in dates" :key="index" @click="$emit('select', dateObj, index)"
            @mouseenter="$emit('mouseenter', dateObj, $event)" @mouseleave="$emit('mouseleave', dateObj, $event)"
            @mousemove="$emit('mousemove', dateObj, $event)" :class="[
                {
                    selected: isSelected(dateObj),
                    today: isToday(dateObj),
                    prev: dateObj.isPrevMonth,
                    next: dateObj.isNextMonth
                },
                dayClass(dateObj, index)
            ]" :style="dayStyle(dateObj, index)" class="day pointer relative">
            <div class="day__cell">
                <span class="day__number">
                    <slot :date-obj="dateObj" :index="index">
                        {{ dateObj.date.getDate() }}
                    </slot>
                </span>
            </div>
        </div>
    </div>
</template>
