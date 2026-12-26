<script setup>
import { useCalendarGrid } from '@/shared/ui/date-picker/composables/useCalendarGrid.js'
import CalendarGrid from '@/shared/ui/date-picker/CalendarGrid.vue'
import AppTooltip from '@/shared/ui/feedback/messaging/AppTooltip.vue'

const props = defineProps({
    calendar: { type: Object, default: null },
    isSelected: { type: Function, required: true },
    showToday: { type: Boolean, default: true },
    dayClass: { type: Function, default: () => ({}) },
    dayStyle: { type: Function, default: () => ({}) },
    dayTooltip: { type: Boolean, default: false }
})

const {
    currentDate,
    viewMode,
    currentMonthName,
    currentYear,
    yearsRangeTitle,
    localizedMonths,
    localizedDaysOfWeek,
    dates,
    years,
    isToday,
    selectMonth,
    selectYear,
    prevBtnAction,
    nextBtnAction,
    goToToday
} = props.calendar || useCalendarGrid()

defineEmits([
    'select-date',
    'day-mouseenter',
    'day-mouseleave',
    'day-mousemove',
    'month-mouseenter',
    'month-mouseleave',
    'month-mousemove'
])
</script>

<template>
    <div class="f fdc calendar-picker-panel g12">
        <div class="header f faic fjcsb">
            <div class="header-bar">
                <div class="header-title f faic g6">
                    <template v-if="viewMode === 'days'">
                        <AppTooltip text="Выбрать месяц" size="sm">
                            <AppButton
                                class="month-btn pointer"
                                data-btn-anim-skip="true"
                                @click="viewMode = 'months'"
                            >
                                {{ currentMonthName }}
                            </AppButton>
                        </AppTooltip>
                        <AppTooltip text="Выбрать год" size="sm">
                            <AppButton
                                class="year-btn pointer"
                                data-btn-anim-skip="true"
                                @click="viewMode = 'years'"
                            >
                                {{ currentYear }}
                            </AppButton>
                        </AppTooltip>
                    </template>
                    <AppTooltip v-else-if="viewMode === 'months'" text="Выбрать год" size="sm">
                        <AppButton
                            class="year-btn pointer"
                            data-btn-anim-skip="true"
                            @click="viewMode = 'years'"
                        >
                            {{ currentYear }}
                        </AppButton>
                    </AppTooltip>
                    <span v-else class="decade-title">{{ yearsRangeTitle }}</span>
                </div>
                <div class="f faic g12">
                    <slot name="actions" />
                    <Transition name="header-btn">
                        <AppButton
                            v-if="showToday"
                            class="month-btn today-btn pointer"
                            @click="goToToday()"
                        >
                            Сегодня
                        </AppButton>
                    </Transition>
                    <AppTooltip
                        :text="
                            viewMode === 'days'
                                ? 'Предыдущий месяц'
                                : viewMode === 'months'
                                  ? 'Предыдущий год'
                                  : 'Предыдущий период'
                        "
                        size="sm"
                    >
                        <AppButton
                            class="prev__btn pointer"
                            data-btn-anim-skip="true"
                            :aria-label="
                                viewMode === 'days' ? 'Предыдущий месяц' : 'Предыдущий период'
                            "
                            @click="prevBtnAction()"
                        >
                            <svg
                                width="24"
                                height="25"
                                viewBox="0 0 24 25"
                                fill="none"
                                xmlns="http://www.w3.org/2000/svg"
                            >
                                <path
                                    d="M11.19 8.44L8.56999 11.06C7.79999 11.83 7.79999 13.09 8.56999 13.86L15.09 20.38"
                                    stroke="currentColor"
                                    stroke-width="1.5"
                                    stroke-miterlimit="10"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                />
                                <path
                                    d="M15.09 4.54001L14.05 5.58001"
                                    stroke="currentColor"
                                    stroke-width="1.5"
                                    stroke-miterlimit="10"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                />
                            </svg>
                        </AppButton>
                    </AppTooltip>
                    <AppTooltip
                        :text="
                            viewMode === 'days'
                                ? 'Следующий месяц'
                                : viewMode === 'months'
                                  ? 'Следующий год'
                                  : 'Следующий период'
                        "
                        size="sm"
                    >
                        <AppButton
                            class="next__btn pointer"
                            data-btn-anim-skip="true"
                            :aria-label="
                                viewMode === 'days' ? 'Следующий месяц' : 'Следующий период'
                            "
                            @click="nextBtnAction()"
                        >
                            <svg
                                width="24"
                                height="25"
                                viewBox="0 0 24 25"
                                fill="none"
                                xmlns="http://www.w3.org/2000/svg"
                            >
                                <path
                                    d="M12.9 8.44L15.52 11.06C16.29 11.83 16.29 13.09 15.52 13.86L9 20.37"
                                    stroke="currentColor"
                                    stroke-width="1.5"
                                    stroke-miterlimit="10"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                />
                                <path
                                    d="M9 4.54001L10.04 5.58001"
                                    stroke="currentColor"
                                    stroke-width="1.5"
                                    stroke-miterlimit="10"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                />
                            </svg>
                        </AppButton>
                    </AppTooltip>
                </div>
            </div>
        </div>

        <div class="date-picker-container">
            <div v-if="viewMode === 'days'" class="days-view-container">
                <CalendarGrid
                    :dates="dates"
                    :localized-days-of-week="localizedDaysOfWeek"
                    :is-selected="isSelected"
                    :is-today="isToday"
                    :day-class="dayClass"
                    :day-style="dayStyle"
                    :day-tooltip="dayTooltip"
                    @select="$emit('select-date', $event)"
                    @mouseenter="(date, event) => $emit('day-mouseenter', date, event)"
                    @mouseleave="(date, event) => $emit('day-mouseleave', date, event)"
                    @mousemove="(date, event) => $emit('day-mousemove', date, event)"
                />
            </div>
            <div v-else-if="viewMode === 'months'" class="months-grid">
                <AppButton
                    v-for="(monthName, index) in localizedMonths"
                    :key="monthName"
                    class="month-cell"
                    data-btn-anim-skip="true"
                    :class="{
                        active: currentDate.getMonth() === index,
                        current:
                            new Date().getMonth() === index &&
                            new Date().getFullYear() === currentDate.getFullYear()
                    }"
                    @click="selectMonth(index)"
                    @mouseenter="$emit('month-mouseenter', index, $event)"
                    @mouseleave="$emit('month-mouseleave', index, $event)"
                    @mousemove="$emit('month-mousemove', index, $event)"
                >
                    {{ monthName }}
                </AppButton>
            </div>
            <div v-else class="years-grid">
                <AppButton
                    v-for="year in years"
                    :key="year"
                    class="year-cell"
                    data-btn-anim-skip="true"
                    :hint-u="'Выбрать ' + year"
                    :class="{
                        active: currentDate.getFullYear() === year,
                        current: new Date().getFullYear() === year
                    }"
                    @click="selectYear(year)"
                >
                    {{ year }}
                </AppButton>
            </div>
            <slot name="overlay" />
        </div>
    </div>
</template>
<style>
.calendar-picker-panel {
    container: calendar-panel / inline-size;
    width: 100%;
}

.date-picker-dropdown .dropdown__button {
    padding: 0 var(--padding-24);
    background-color: var(--surface-control);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--border-control);
    border-radius: var(--ui-radius);
    cursor: pointer;
    height: var(--control-height-standard);
    transition:
        background-color var(--app-transition-speed),
        color var(--app-transition-speed),
        box-shadow var(--app-transition-speed),
        transform var(--app-transition-speed) var(--motion-ease-standard);
}

.date-picker-dropdown.dropdown__open .dropdown__button,
.date-picker-dropdown .dropdown__button.active {
    border-radius: var(--ui-radius) var(--ui-radius) 0 0;
    box-shadow: 0 -1px 0 0 var(--border-control) inset;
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
        opacity var(--app-transition-speed),
        transform var(--app-transition-speed);
}

.calendar-picker-panel > .header {
    color: var(--text-primary);
    font-size: var(--font-size-20);
    text-transform: capitalize;
    gap: var(--gap-12);
}

.calendar-picker-panel > .header > .header-bar {
    display: contents;
}

.calendar-picker-panel > .header .month-btn,
.calendar-picker-panel > .header .year-btn {
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--border-control);
    cursor: pointer;
    transition:
        background-color var(--app-transition-speed),
        opacity var(--app-transition-speed);
}

.calendar-picker-panel > .header .prev__btn,
.calendar-picker-panel > .header .next__btn {
    width: 36px;
    height: 36px;
    border-radius: 100%;
    background: var(--surface-subtle);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--border-control);
    cursor: pointer;
    transition: background-color var(--app-transition-speed);
}

.date-picker-container {
    color: var(--text-primary);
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
    transition:
        background-color var(--app-transition-speed),
        color var(--app-transition-speed),
        box-shadow var(--app-transition-speed),
        transform var(--app-transition-speed) var(--motion-ease-standard);
    will-change: transform;
}

.date-picker-dropdown .header-title span,
.datepicker .header-title span {
    transition: opacity var(--motion-duration-standard);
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
    background: var(--surface-subtle);
    border-radius: var(--ui-radius);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--border-control);
    font-size: var(--font-size-16);
    cursor: pointer;
    transition:
        background-color var(--app-transition-speed),
        color var(--app-transition-speed),
        box-shadow var(--app-transition-speed),
        transform var(--app-transition-speed) var(--motion-ease-standard);
    position: relative;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.month-cell.active,
.year-cell.active {
    background-color: var(--surface-selected);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 2px var(--interactive-color);
}

.month-cell.current,
.year-cell.current {
    box-shadow: inset 0 0 0 2px var(--interactive-color);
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
    transition:
        background-color var(--app-transition-speed),
        color var(--app-transition-speed),
        box-shadow var(--app-transition-speed),
        transform var(--app-transition-speed) var(--motion-ease-standard);
}

.date-picker-dropdown .calendar-grid .day.prev,
.date-picker-dropdown .calendar-grid .day.next {
    pointer-events: none;
    opacity: 0.4;
}

.date-picker-dropdown .calendar-grid .day .day__cell {
    border-radius: var(--ui-radius);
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
    border-radius: 100%;
    box-shadow: 0 0 0 0 var(--interactive-color);
    transition: box-shadow var(--app-transition-speed) var(--motion-ease-in-out);
    pointer-events: none;
}

.date-picker-dropdown .calendar-grid .day.today .day__cell::before {
    box-shadow: 0 0 0 2px var(--interactive-color);
}

.date-picker-dropdown .calendar-grid .day.selected .day__cell {
    transition:
        background-color var(--app-transition-speed),
        color var(--app-transition-speed),
        box-shadow var(--app-transition-speed),
        transform var(--app-transition-speed) var(--motion-ease-standard);
    gap: var(--gap-12);
    position: relative;
    background-color: var(--surface-selected);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 2px var(--interactive-color);
    border-radius: var(--ui-radius);
}

.date-picker-dropdown .calendar-grid .weekday {
    cursor: default;
}

@container calendar-panel (max-width: 768px) {
    .date-picker-dropdown .dropdown__button {
        height: var(--control-height-medium);
    }

    .date-picker-dropdown .month-cell::after,
    .date-picker-dropdown .year-cell::after,
    .date-picker-dropdown .calendar-grid .day__cell::after {
        display: none !important;
    }

    .calendar-picker-panel > .header,
    .date-picker-dropdown .header {
        font-size: var(--font-size-16);
        padding: var(--padding-6) var(--padding-12) var(--padding-4);
        gap: var(--gap-6);
    }

    .calendar-picker-panel > .header .month-btn,
    .calendar-picker-panel > .header .year-btn {
        font-size: var(--font-size-14);
        padding: var(--padding-4) var(--padding-12);
        border-radius: var(--ui-radius);
    }

    .calendar-picker-panel > .header .prev__btn,
    .calendar-picker-panel > .header .next__btn {
        width: 30px;
        height: 30px;
    }

    .months-grid,
    .years-grid {
        gap: var(--gap-6);
        padding: var(--padding-6) 0;
    }

    .month-cell,
    .year-cell {
        height: 38px;
        font-size: var(--font-size-13);
        border-radius: var(--ui-radius);
    }

    .date-picker-dropdown .calendar-grid.days {
        row-gap: var(--gap-2);
    }

    .date-picker-dropdown .calendar-grid .day__cell {
        height: 34px;
        width: 34px;
    }

    .date-picker-dropdown .calendar-grid .day__number {
        font-size: var(--font-size-14);
    }

    .date-picker-dropdown .calendar-grid .weekday {
        font-size: var(--font-size-12);
        height: 30px;
    }
}

.date-picker-dropdown .dropdown__menu,
.dropdown__menu.date-picker-menu {
    top: 80px;
    width: min(440px, 100%);
    max-width: 100%;
    max-height: min(90dvh, 680px);
    overflow-y: auto;
    box-shadow:
        var(--shadow-elevation-medium),
        inset 0 0 0 1px var(--main-color-mutted-4);
}

.date-picker-dropdown .calendar-grid .day,
.date-picker-dropdown .calendar-grid .weekday {
    color: var(--text-primary);
}

.date-picker-dropdown .calendar-grid .day.prev,
.date-picker-dropdown .calendar-grid .day.next {
    color: var(--text-secondary);
}

.date-picker-time-step {
    gap: var(--gap-12);
}

.date-picker-time-step__date {
    color: var(--text-primary);
    font-size: var(--font-size-14);
    font-weight: 600;
    text-align: center;
}

.date-picker-time-step__picker {
    padding: 0 var(--padding-16) var(--padding-12);
}

@container calendar-panel (max-width: 1440px) {
    .calendar-picker-panel > .header,
    .date-picker-dropdown .header {
        text-transform: capitalize;
        font-size: var(--font-size-16);
        gap: var(--gap-12);
    }
}

@container calendar-panel (max-width: 768px) {
    .calendar-picker-panel > .header,
    .date-picker-dropdown .header {
        font-size: var(--font-size-14);
        gap: var(--gap-6);
    }
}
</style>
