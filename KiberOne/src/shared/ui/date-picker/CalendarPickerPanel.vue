<script setup>
import CalendarGrid from '@/shared/ui/date-picker/CalendarGrid.vue'

defineProps({
    currentDate: { type: Date, required: true },
    viewMode: { type: String, default: 'days' },
    currentMonthName: { type: String, default: '' },
    currentYear: { type: Number, required: true },
    yearsRangeTitle: { type: String, default: '' },
    localizedMonths: { type: Array, required: true },
    localizedDaysOfWeek: { type: Array, required: true },
    dates: { type: Array, required: true },
    years: { type: Array, required: true },
    isSelected: { type: Function, required: true },
    isToday: { type: Function, required: true },
    dayClass: { type: Function, default: () => ({}) },
    dayStyle: { type: Function, default: () => ({}) }
})

defineEmits([
    'update:viewMode',
    'select-date',
    'select-month',
    'select-year',
    'previous',
    'next',
    'day-mouseenter',
    'day-mouseleave',
    'day-mousemove',
    'month-mouseenter',
    'month-mouseleave',
    'month-mousemove'
])
</script>

<template>
    <div class="f fdc calendar-picker-panel">
        <div class="header f faic fjcsb">
            <div class="header-title f faic g6">
                <template v-if="viewMode === 'days'">
                    <AppButton class="month-btn pointer" data-btn-anim-skip="true"
                        @click="$emit('update:viewMode', 'months')">
                        {{ currentMonthName }}
                    </AppButton>
                    <AppButton class="year-btn pointer" data-btn-anim-skip="true"
                        @click="$emit('update:viewMode', 'years')">
                        {{ currentYear }}
                    </AppButton>
                </template>
                <AppButton v-else-if="viewMode === 'months'" class="year-btn pointer" data-btn-anim-skip="true"
                    @click="$emit('update:viewMode', 'years')">
                    {{ currentYear }}
                </AppButton>
                <span v-else class="decade-title">{{ yearsRangeTitle }}</span>
            </div>
            <div class="f faic g24">
                <slot name="actions" />
                <AppButton class="prev__btn pointer" data-btn-anim-skip="true" title="Предыдущий месяц"
                    aria-label="Предыдущий период" @click="$emit('previous')">
                    <svg width="24" height="25" viewBox="0 0 24 25" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M11.19 8.44L8.56999 11.06C7.79999 11.83 7.79999 13.09 8.56999 13.86L15.09 20.38"
                            stroke="white" stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round"
                            stroke-linejoin="round" />
                        <path d="M15.09 4.54001L14.05 5.58001" stroke="white" stroke-width="1.5" stroke-miterlimit="10"
                            stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </AppButton>
                <AppButton class="next__btn pointer" data-btn-anim-skip="true" title="Следующий месяц"
                    aria-label="Следующий период" @click="$emit('next')">
                    <svg width="24" height="25" viewBox="0 0 24 25" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12.9 8.44L15.52 11.06C16.29 11.83 16.29 13.09 15.52 13.86L9 20.37" stroke="white"
                            stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round" />
                        <path d="M9 4.54001L10.04 5.58001" stroke="white" stroke-width="1.5" stroke-miterlimit="10"
                            stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </AppButton>
            </div>
        </div>

        <div class="date-picker-container">
            <div v-if="viewMode === 'days'" class="days-view-container">
                <CalendarGrid :dates="dates" :localized-days-of-week="localizedDaysOfWeek" :is-selected="isSelected"
                    :is-today="isToday" :day-class="dayClass" :day-style="dayStyle"
                    @select="$emit('select-date', $event)"
                    @mouseenter="(date, event) => $emit('day-mouseenter', date, event)"
                    @mouseleave="(date, event) => $emit('day-mouseleave', date, event)"
                    @mousemove="(date, event) => $emit('day-mousemove', date, event)" />
            </div>
            <div v-else-if="viewMode === 'months'" class="months-grid">
                <AppButton v-for="(monthName, index) in localizedMonths" :key="monthName" class="month-cell"
                    data-btn-anim-skip="true" :class="{
                        active: currentDate.getMonth() === index,
                        current:
                            new Date().getMonth() === index &&
                            new Date().getFullYear() === currentDate.getFullYear()
                    }" @click="$emit('select-month', index)" @mouseenter="$emit('month-mouseenter', index, $event)"
                    @mouseleave="$emit('month-mouseleave', index, $event)"
                    @mousemove="$emit('month-mousemove', index, $event)">
                    {{ monthName }}
                </AppButton>
            </div>
            <div v-else class="years-grid">
                <AppButton v-for="year in years" :key="year" class="year-cell" data-btn-anim-skip="true" :class="{
                    active: currentDate.getFullYear() === year,
                    current: new Date().getFullYear() === year
                }" @click="$emit('select-year', year)">
                    {{ year }}
                </AppButton>
            </div>
            <slot name="overlay" />
        </div>
    </div>
</template>
<style>
.date-picker-dropdown .dropdown__button {
    padding: 0 var(--padding-24);
    background-color: var(--interactive-color);
    color: var(--white);
    border-radius: var(--border-radius-30);
    cursor: pointer;
    transition: all var(--app-transition-speed);
}

.date__picker__wraper .prev__btn:hover {
    transform: translateX(-3px);
}

.date__picker__wraper .next__btn:hover {
    transform: translateX(3px);
}


.date-picker-dropdown .dropdown__button.h-80 {
    height: 80px;
}

.date-picker-dropdown .dropdown__button.h-55 {
    height: 55px;
}

.date-picker-dropdown.dropdown__open .dropdown__button,
.date-picker-dropdown .dropdown__button.active {
    border-radius: var(--border-upper-radius-30);
    box-shadow: 0 -1px 0 0 var(--white) inset;
}

.date-picker-dropdown .header span {
    cursor: pointer;
    text-transform: capitalize;
}

.calendar-picker-panel .header button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0;
    background: var(--transparent);
    color: inherit;
    font: inherit;
    text-transform: capitalize;
    transition:
        opacity var(--app-transition-speed), transform var(--app-transition-speed);
}

.calendar-picker-panel>.header {
    color: var(--white);
    font-size: 20px;
    text-transform: capitalize;
    padding: var(--padding-12) var(--padding-12) 0;
}

.date-picker-container {
    color: var(--white);
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.date-picker-container__scroll {
    padding: var(--padding-24) 0;
}

.date-picker-container .poiner {
    cursor: pointer;
}

.date-picker-container .date {
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
}

.calendar-picker-panel .header span,
.date-picker-dropdown .header span {
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    padding: 0;
    transition: all var(--app-transition-speed);
    will-change: transform;
}

.calendar-picker-panel .header-title button:hover {
    opacity: 0.8;
}

.date-picker-dropdown .header-title span,
.datepicker .header-title span {
    transition: opacity var(--motion-duration-standard);
}

.date-picker-dropdown .header-title span:hover,
.datepicker .header-title span:hover {
    opacity: 0.8;
}

.date-picker-dropdown .combo-picker-content {
    background: var(--surface-raised);
}

.months-grid,
.years-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: var(--gap-12);
    padding: var(--padding-12) 0;
}

.month-cell,
.year-cell {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 60px;
    background: var(--main-color-mutted-7);
    border-radius: var(--border-radius-20);
    color: var(--white);
    font-size: 16px;
    cursor: pointer;
    transition: all var(--app-transition-speed) var(--motion-ease-spring);
    position: relative;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.month-cell:hover,
.year-cell:hover {
    background: var(--main-color);
    box-shadow: 0 0 0 2px var(--white);
}

.month-cell.active,
.year-cell.active {
    background-color: var(--red);
    box-shadow: 0 0 0 2px var(--white);
}

.month-cell.current,
.year-cell.current {
    box-shadow: 0 0 0 2px var(--white) inset;
}

.date-picker-dropdown .calendar-grid.days {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    row-gap: var(--gap-6);
    justify-items: center;
}

.date-picker-dropdown .calendar-grid .day {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    transition: all var(--app-transition-speed);
}

.date-picker-dropdown .calendar-grid .day.prev,
.date-picker-dropdown .calendar-grid .day.next {
    pointer-events: none;
    opacity: 0.4;
}

.date-picker-dropdown .calendar-grid .day .day__cell {
    border-radius: var(--border-radius-30);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-in-out),
        border-radius var(--app-transition-speed) var(--motion-ease-in-out);
    display: flex;
    align-items: center;
    justify-content: center;
    height: 54px;
    width: 100%;
    position: relative;
}

.date-picker-dropdown .calendar-grid .day .day__number {
    position: relative;
    z-index: 3;
    display: flex;
    align-items: center;
    justify-content: center;
}

.date-picker-dropdown .calendar-grid .day .day__cell::before {
    content: '';
    position: absolute;
    width: 40px;
    height: 40px;
    left: 50%;
    top: 50%;
    transform: translate(-50%, -50%);
    border-radius: var(--border-radius-100);
    box-shadow: 0 0 0 0 var(--white);
    transition: box-shadow var(--app-transition-speed) var(--motion-ease-in-out);
    pointer-events: none;
}

.date-picker-dropdown .calendar-grid .day.today .day__cell::before {
    box-shadow: 0 0 0 2px var(--white);
}

.date-picker-dropdown .calendar-grid .day:hover:not(.selected):not(.prev):not(.next):not(.today) .day__cell::before {
    box-shadow: 0 0 0 2px var(--white);
}

.date-picker-dropdown .calendar-grid .day.selected .day__cell {
    transition: all var(--app-transition-speed);
    gap: var(--gap-12);
    position: relative;
    background-color: var(--red);
    border-radius: var(--border-radius-30);
    box-shadow: 0 0 0 2px var(--white) inset;
}

.date-picker-dropdown .calendar-grid .day.selected .day__cell::after {
    transition: all var(--app-transition-speed);
    background-image: var(--checkmark-icon);
    width: 24px;
    height: 24px;
    display: block;
    content: '';
}

.date-picker-dropdown .calendar-grid .weekday {
    cursor: default;
}

@media all and (max-width: 768px) {

    .date-picker-dropdown .month-cell::after,
    .date-picker-dropdown .year-cell::after,
    .date-picker-dropdown .calendar-grid .day__cell::after {
        display: none !important;
    }
}

.date-picker-dropdown .dropdown__menu,
.dropdown__menu.date-picker-menu {
    top: 80px;
}

@media all and (max-width: 1440px) {

    .calendar-picker-panel>.header,
    .date-picker-dropdown .header {
        text-transform: capitalize;
        font-size: 20px;
        padding: var(--padding-12) var(--padding-12) 0;
    }
}
</style>
