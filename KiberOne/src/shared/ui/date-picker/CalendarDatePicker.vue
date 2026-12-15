<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useTaskStore } from '@/features/staff/stores/taskStore.js'
import { useCalendarGrid } from '@/shared/ui/date-picker/composables/useCalendarGrid.js'
import CalendarPickerPanel from '@/shared/ui/date-picker/CalendarPickerPanel.vue'

const props = defineProps({
    month: {
        type: Date,
        default: null
    }
})

const emit = defineEmits(['reset-dates', 'datesSelected', 'month-change'])

const modalStore = useModalStore()
const taskStore = useTaskStore()

const parseTaskDate = (dateValue) => {
    if (!dateValue) return null
    if (dateValue instanceof Date) return dateValue
    const value = String(dateValue)
    const parts = value.includes('.') ? value.split('.') : value.split('-')
    if (parts.length < 3) {
        const parsed = new Date(value)
        return Number.isNaN(parsed.getTime()) ? null : parsed
    }
    if (value.includes('.')) {
        return new Date(Number(parts[2]), Number(parts[1]) - 1, Number(parts[0]))
    }
    return new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
}

const BIRTHDAY_WINDOW_MONTHS = 3

const tasks = computed(() => taskStore.tasks)

const {
    currentDate,
    localizedDaysOfWeek,
    localizedMonths,
    currentMonthName,
    currentYear,
    dates,
    isToday,
    viewMode,
    years,
    yearsRangeTitle,
    selectMonth,
    selectYear,
    prevBtnAction,
    nextBtnAction
} = useCalendarGrid()

const selectedDates = ref([])
const startSelectionDate = ref(null)
const endSelectionDate = ref(null)

const isCurrentMonth = computed(() => {
    const today = new Date()
    return (
        currentDate.value.getFullYear() === today.getFullYear() &&
        currentDate.value.getMonth() === today.getMonth()
    )
})

const isResetVisible = computed(() => selectedDates.value.length > 0 || !isCurrentMonth.value)

const resetButtonTitle = computed(() =>
    selectedDates.value.length > 0
        ? 'Сбросить выбранные даты'
        : 'Вернуться к текущему месяцу'
)

const tooltip = ref({
    visible: false,
    events: [],
    x: 0,
    y: 0,
    isMonth: false
})

const showMonthTooltip = (monthIndex, event) => {
    const year = currentDate.value.getFullYear()
    const matchingEvents = tasks.value.filter((task) => {
        if (!task || !task.date) return false
        const taskDate = parseTaskDate(task.date)
        return taskDate && taskDate.getFullYear() === year && taskDate.getMonth() === monthIndex
    })

    if (matchingEvents.length > 0) {
        tooltip.value.visible = true
        tooltip.value.isMonth = true
        tooltip.value.events = matchingEvents
        let x = event.pageX + 15
        let y = event.pageY + 15

        if (x + 300 > window.innerWidth) {
            x = event.pageX - 315
        }

        const estimatedHeight = Math.min(matchingEvents.length * 40, 300)
        if (y + estimatedHeight > window.innerHeight + window.scrollY) {
            y = event.pageY - estimatedHeight - 15
        }

        tooltip.value.x = x
        tooltip.value.y = y
    } else {
        tooltip.value.visible = false
    }
}

const isSelected = (dateObj) => {
    return selectedDates.value.some(
        (selected) =>
            dateObj &&
            dateObj.date instanceof Date &&
            selected.toDateString() === dateObj.date.toDateString()
    )
}

const resetSelection = () => {
    selectedDates.value = []
    startSelectionDate.value = null
    endSelectionDate.value = null
    currentDate.value = new Date()
    emit('reset-dates', [])
}

const selectDate = (dateObj) => {
    if (startSelectionDate.value && endSelectionDate.value) {
        resetSelection()
        startSelectionDate.value = new Date(dateObj.date)
        selectedDates.value = [startSelectionDate.value]
        endSelectionDate.value = null
    } else if (startSelectionDate.value && !endSelectionDate.value) {
        endSelectionDate.value = new Date(dateObj.date)
        selectedDates.value.push(endSelectionDate.value)

        // Сначала считаем маршрут, потом пытаемся закрыть
        updateRoute()

        if (typeof modalStore.closeDatepicker === 'function') {
            modalStore.closeDatepicker()
        }
    } else {
        resetSelection()
        startSelectionDate.value = new Date(dateObj.date)
        selectedDates.value = [startSelectionDate.value]
    }

    // Если еще не посчитали (для первого клика)
    if (!endSelectionDate.value) {
        updateRoute()
    }

    emit('datesSelected', selectedDates.value)
}

const updateRoute = () => {
    if (startSelectionDate.value && endSelectionDate.value) {
        const start = new Date(Math.min(startSelectionDate.value, endSelectionDate.value))
        start.setHours(0, 0, 0, 0)
        const end = new Date(Math.max(startSelectionDate.value, endSelectionDate.value))
        end.setHours(23, 59, 59, 999)

        const prevMonth = new Date(
            currentDate.value.getFullYear(),
            currentDate.value.getMonth() - 1,
            1
        )
        const currentDates = getDatesForMonth(currentDate.value)
        const nextMonth = new Date(
            currentDate.value.getFullYear(),
            currentDate.value.getMonth() + 1,
            1
        )

        const prevDates = getDatesForMonth(prevMonth)
        const nextDates = getDatesForMonth(nextMonth)

        const allDates = [...prevDates, ...currentDates, ...nextDates]

        selectedDates.value = allDates
            .filter((dateObj) => dateObj.date >= start && dateObj.date <= end)
            .map((dateObj) => dateObj.date)
    }
}

const getDatesForMonth = (month) => {
    const dates = []
    const year = month.getFullYear()
    const monthIndex = month.getMonth()
    const startOfMonth = new Date(year, monthIndex, 1)
    const endOfMonth = new Date(year, monthIndex + 1, 0)
    const firstDayOfMonth = (startOfMonth.getDay() + 6) % 7
    const lastDayOfMonth = (endOfMonth.getDay() + 6) % 7
    const prevMonth = new Date(year, monthIndex, 0)
    const prevMonthDaysCount = prevMonth.getDate()

    for (let i = 0; i < firstDayOfMonth; i++) {
        const day = prevMonthDaysCount - firstDayOfMonth + i + 1
        dates.push({
            date: new Date(year, monthIndex - 1, day),
            isPrevMonth: true,
            isNextMonth: false
        })
    }

    for (let day = 1; day <= endOfMonth.getDate(); day++) {
        dates.push({
            date: new Date(year, monthIndex, day),
            isPrevMonth: false,
            isNextMonth: false
        })
    }

    const nextMonthDaysToAdd = 6 - lastDayOfMonth
    for (let day = 1; day <= nextMonthDaysToAdd; day++) {
        dates.push({
            date: new Date(year, monthIndex + 1, day),
            isPrevMonth: false,
            isNextMonth: true
        })
    }

    return dates
}

const isRouteStart = (dateObj) => {
    if (!startSelectionDate.value || !endSelectionDate.value) return false

    const isStart = dateObj.date.toDateString() === startSelectionDate.value.toDateString()
    const isReverse = startSelectionDate.value > endSelectionDate.value
    return isStart ? (isReverse ? 'reverse-l' : 'route-start') : false
}

const isRouteEnd = (dateObj) => {
    if (!startSelectionDate.value || !endSelectionDate.value) return false

    const isEnd = dateObj.date.toDateString() === endSelectionDate.value.toDateString()
    const isReverse = startSelectionDate.value > endSelectionDate.value
    return isEnd ? (isReverse ? 'reverse-r' : 'route-end') : false
}

const hasEvent = (dateObj) => {
    if (!dateObj || !dateObj.date) return false
    return tasks.value.some((task) => {
        if (!task || !task.date) return false
        const taskDate = parseTaskDate(task.date)
        const calendarDate = new Date(dateObj.date)
        if (!taskDate) return false

        return taskDate.toDateString() === calendarDate.toDateString()
    })
}

const isIntermediate = (dateObj) => {
    if (!startSelectionDate.value || !endSelectionDate.value || !dateObj || !dateObj.date)
        return false

    const start = new Date(Math.min(startSelectionDate.value, endSelectionDate.value))
    start.setHours(0, 0, 0, 0)
    const end = new Date(Math.max(startSelectionDate.value, endSelectionDate.value))
    end.setHours(0, 0, 0, 0)
    const current = new Date(dateObj.date)
    current.setHours(0, 0, 0, 0)

    return current > start && current < end
}

const isStartOfRange = (dateObj) => {
    if (!startSelectionDate.value) return false
    const start = endSelectionDate.value
        ? new Date(Math.min(startSelectionDate.value, endSelectionDate.value))
        : startSelectionDate.value
    return dateObj.date.toDateString() === start.toDateString()
}

const isEndOfRange = (dateObj) => {
    if (!startSelectionDate.value || !endSelectionDate.value) return false
    const end = new Date(Math.max(startSelectionDate.value, endSelectionDate.value))
    return dateObj.date.toDateString() === end.toDateString()
}

const isRowStart = (dateObj, index) => {
    if (!isSelected(dateObj)) return false
    if (index % 7 === 0) return true
    const prevDateObj = dates.value[index - 1]
    return !prevDateObj || !isSelected(prevDateObj)
}

const isRowEnd = (dateObj, index) => {
    if (!isSelected(dateObj)) return false
    if (index % 7 === 6) return true
    const nextDateObj = dates.value[index + 1]
    return !nextDateObj || !isSelected(nextDateObj)
}

const truncateDescription = (description) => {
    const maxLength = 20
    return description.length > maxLength ? description.slice(0, maxLength) + '...' : description
}

const getCount = (events, type) => {
    return events.filter((e) => e.title === type).length
}

const showTooltip = (dateObj, event) => {
    const calendarDate = new Date(dateObj.date)

    const matchingEvents = tasks.value.filter((task) => {
        const taskDate = parseTaskDate(task.date)
        return taskDate && taskDate.toDateString() === calendarDate.toDateString()
    })

    if (matchingEvents.length > 0) {
        tooltip.value.visible = true
        tooltip.value.isMonth = false
        tooltip.value.events = matchingEvents
        // Базовое позиционирование
        let x = event.pageX + 15
        let y = event.pageY + 15

        // Защита от вылета за правый край
        if (x + 300 > window.innerWidth) {
            x = event.pageX - 315
        }

        // Защита от вылета за нижний край (примерная высота)
        const estimatedHeight = Math.min(matchingEvents.length * 40, 300)
        if (y + estimatedHeight > window.innerHeight + window.scrollY) {
            y = event.pageY - estimatedHeight - 15
        }

        tooltip.value.x = x
        tooltip.value.y = y
    } else {
        tooltip.value.visible = false
    }
}

const hideTooltip = () => {
    tooltip.value.visible = false
}

const moveTooltip = (event) => {
    if (tooltip.value.visible) {
        tooltip.value.x = event.pageX + 10
        tooltip.value.y = event.pageY + 10
    }
}

const taskTypeTranslations = {
    task: 'Задача',
    note: 'Заметка',
    happy: 'День рождения'
}

const translateTaskType = (type) => {
    return taskTypeTranslations[type] || type
}

const formatTime24Hour = (timeString) => {
    if (!timeString) return '00:00'
    const parts = timeString.split(':')
    const hours = parts[0] ? Number(parts[0]) : 0
    const minutes = parts[1] ? Number(parts[1]) : 0
    return `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}`
}

const getDayClass = (dateObj, index) => {
    const selected = isSelected(dateObj)
    const rowStart = selected && isRowStart(dateObj, index)
    const rowEnd = selected && isRowEnd(dateObj, index)

    return {
        'range-start': isStartOfRange(dateObj),
        'range-end': isEndOfRange(dateObj),
        'is-row-start': rowStart,
        'is-row-end': rowEnd,
        'is-row-intermediate': selected && !rowStart && !rowEnd,
        intermediate: isIntermediate(dateObj),
        'has-event': hasEvent(dateObj),
        [isRouteStart(dateObj)]: isRouteStart(dateObj),
        [isRouteEnd(dateObj)]: isRouteEnd(dateObj)
    }
}

const getDayStyle = (dateObj) => {
    if (!isSelected(dateObj)) return {}
    const start =
        startSelectionDate.value && endSelectionDate.value
            ? new Date(Math.min(startSelectionDate.value, endSelectionDate.value))
            : startSelectionDate.value
    if (!start) return {}
    const diffDays = Math.round((dateObj.date.getTime() - start.getTime()) / (1000 * 60 * 60 * 24))
    return diffDays >= 0 ? { '--range-index': diffDays } : {}
}

watch(
    () => props.month,
    (month) => {
        if (!(month instanceof Date) || Number.isNaN(month.getTime())) return
        const year = month.getFullYear()
        const monthIndex = month.getMonth()
        if (
            currentDate.value.getFullYear() === year &&
            currentDate.value.getMonth() === monthIndex
        ) {
            return
        }
        currentDate.value = new Date(year, monthIndex, 1)
    },
    { immediate: true }
)

watch(
    () => [currentDate.value.getFullYear(), currentDate.value.getMonth()],
    ([year, monthIndex]) => {
        emit('month-change', new Date(year, monthIndex, 1))
        const months = []
        for (let offset = -BIRTHDAY_WINDOW_MONTHS; offset <= BIRTHDAY_WINDOW_MONTHS; offset++) {
            const monthDate = new Date(year, monthIndex + offset, 1)
            months.push({ year: monthDate.getFullYear(), month: monthDate.getMonth() })
        }
        taskStore.ensureBirthdayMonths(months)
    },
    { immediate: true }
)

onMounted(() => {
    taskStore.loadTasks()
})
</script>
<template>
    <div class="date__picker__wraper f fdc g12">
        <div class="datepicker f fdc u__s" :class="{ 'has-selection': selectedDates.length > 0 }">
            <CalendarPickerPanel
                :current-date="currentDate"
                :view-mode="viewMode"
                :current-month-name="currentMonthName"
                :current-year="currentYear"
                :years-range-title="yearsRangeTitle"
                :localized-months="localizedMonths"
                :localized-days-of-week="localizedDaysOfWeek"
                :dates="dates"
                :years="years"
                :is-selected="isSelected"
                :is-today="isToday"
                :day-class="getDayClass"
                :day-style="getDayStyle"
                @update:view-mode="viewMode = $event"
                @select-date="selectDate"
                @select-month="selectMonth"
                @select-year="selectYear"
                @previous="prevBtnAction"
                @next="nextBtnAction"
                @day-mouseenter="showTooltip"
                @day-mouseleave="hideTooltip"
                @day-mousemove="(_, event) => moveTooltip(event)"
                @month-mouseenter="showMonthTooltip"
                @month-mouseleave="hideTooltip"
                @month-mousemove="(_, event) => moveTooltip(event)"
            >
                <template #actions>
                    <AppButton
                        @click="resetSelection"
                        class="reset__button pointer"
                        :class="{ 'reset__button--visible': isResetVisible }"
                        :disabled="!isResetVisible"
                        :aria-hidden="!isResetVisible"
                        :aria-label="resetButtonTitle"
                        :tabindex="isResetVisible ? 0 : -1"
                        :title="resetButtonTitle"
                        :hint-u="resetButtonTitle"
                    >
                        <svg
                            width="24"
                            height="24"
                            viewBox="0 0 24 24"
                            fill="none"
                            xmlns="http://www.w3.org/2000/svg"
                        >
                            <path
                                d="M18.01 19.99C16.34 21.25 14.25 22 12 22C6.48 22 3.11 16.44 3.11 16.44M3.11 16.44H7.63M3.11 16.44V21.44M22 12C22 13.82 21.51 15.53 20.66 17M6.03 3.97C7.69 2.73 9.75 2 12 2C18.67 2 22 7.56 22 7.56M22 7.56V2.56M22 7.56H17.56M2 12C2 10.18 2.48 8.47 3.33 7"
                                stroke="white"
                                stroke-width="1.5"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            />
                        </svg>
                    </AppButton>
                </template>
                <template #overlay>
                    <div
                        v-if="tooltip.visible"
                        class="tooltip"
                        :style="{ top: tooltip.y + 'px', left: tooltip.x + 'px' }"
                    >
                        <template v-if="!tooltip.isMonth && tooltip.events.length <= 7">
                            <div v-for="(event, index) in tooltip.events" :key="event.id">
                                {{ translateTaskType(event.title) }},
                                {{ formatTime24Hour(event.time) }}:
                                {{ truncateDescription(event.description) }}
                                <hr
                                    v-if="
                                        tooltip.events.length > 1 &&
                                        index < tooltip.events.length - 1
                                    "
                                    class="horizontal__line"
                                />
                            </div>
                        </template>
                        <template v-else>
                            <div class="summary-info f fdc g6">
                                <p class="summary-title">
                                    Всего событий: {{ tooltip.events.length }}
                                </p>
                                <hr class="horizontal__line" />
                                <p v-if="getCount(tooltip.events, 'task')">
                                    Задач: {{ getCount(tooltip.events, 'task') }}
                                </p>
                                <p v-if="getCount(tooltip.events, 'note')">
                                    Напоминаний:
                                    {{ getCount(tooltip.events, 'note') }}
                                </p>
                                <p v-if="getCount(tooltip.events, 'happy')">
                                    Дней рождений: {{ getCount(tooltip.events, 'happy') }}
                                </p>
                            </div>
                        </template>
                    </div>
                </template>
            </CalendarPickerPanel>
        </div>
    </div>
</template>
<style scoped>
.date__picker__wraper {
    width: 426px;
    max-width: 100%;
    display: flex;
    flex-direction: column;
}

.tooltip {
    position: absolute;
    background-color: var(--main-color-mutted-7);
    box-shadow: 0 0 0 2px var(--white);
    backdrop-filter: blur(2px);
    color: var(--white);
    padding: var(--padding-12) var(--padding-24);
    font-size: 14px;
    border-radius: var(--border-radius-30);
    z-index: 1000;
    pointer-events: none;
    white-space: nowrap;
}

:deep(.has-event:not(.selected))::after {
    content: '';
    display: block;
    position: absolute;
    width: 40px;
    height: 40px;
    left: 50%;
    top: 50%;
    transform: translate(-50%, -50%);
    z-index: 99;
    border-radius: var(--border-radius-100);
    box-shadow: 0 0 0 2px var(--white);
    pointer-events: none;
}

.header {
    text-transform: capitalize;
    font-size: 20px;
    padding: 0;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.header span {
    cursor: pointer;
}

.header button {
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    padding: 0;
    background: var(--transparent);
    color: var(--white);
}

.header-title button,
.header-title span,
.month-btn,
.year-btn,
.decade-title {
    background: var(--transparent);
    padding: 0;
    color: var(--white);
    font-size: 20px;
    font-family: inherit;
    cursor: pointer;
    text-transform: capitalize;
    line-height: 1;
}

.header-title button:hover,
.header-title span:hover {
    opacity: 0.8;
}

.datepicker {
    user-select: none;
    border-radius: var(--border-radius-30);
    display: flex;
    flex-direction: column;
    background-color: var(--interactive-color);
    width: 426px;
    max-width: 100%;
    padding: var(--padding-24);
    gap: var(--gap-12);
    box-sizing: border-box;
    overflow: hidden;
}

.calendar-picker-panel {
    display: flex;
    flex-direction: column;
    gap: var(--gap-24);
    width: 100%;
}

.date-picker-container {
    padding: 0;
    width: 100%;
    font-size: 20px;
    position: relative;
}

.days-view-container {
    width: 100%;
}

.datepicker :deep(.days) {
    display: grid;
    grid-template-columns: repeat(7, 54px);
    width: 378px;
    margin: 0 auto;
    column-gap: 0;
    row-gap: var(--gap-6);
    justify-content: center;
}

.datepicker :deep(.day.prev),
.datepicker :deep(.day.next) {
    pointer-events: none;
    opacity: 0.4;
}

.datepicker :deep(.day .day__cell) {
    box-shadow: none;
    border-radius: var(--border-radius-30);
    transition:
        background-color var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard),
        border-radius var(--motion-duration-quick) var(--motion-ease-standard);
    display: flex;
    align-items: center;
    justify-content: center;
    height: 54px;
    width: 54px;
    box-sizing: border-box;
    position: relative;
    z-index: 1;
}

.datepicker :deep(.day .day__number) {
    position: relative;
    z-index: 3;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    font-weight: 500;
}

.datepicker :deep(.weekday) {
    cursor: default;
    user-select: none;
    text-transform: lowercase;
    font-size: 15px;
    font-weight: 500;
    opacity: 0.9;
    display: flex;
    align-items: center;
    justify-content: center;
    height: 54px;
    width: 54px;
    box-sizing: border-box;
}

.datepicker :deep(.day) {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 54px;
    width: 54px;
    box-sizing: border-box;
    position: relative;
    border-radius: 0;
}

.datepicker :deep(.day.selected .day__cell) {
    background-color: var(--calendar-range-bg, var(--white-mutted-25));
    border-radius: var(--border-radius-0);
    box-shadow:
        0 2px 0 0 var(--white) inset,
        0 -2px 0 0 var(--white) inset;
}

.datepicker :deep(.day.selected.is-row-intermediate .day__cell),
.datepicker :deep(.day.selected.intermediate:not(.is-row-start):not(.is-row-end) .day__cell) {
    border-radius: var(--border-radius-0) !important;
    box-shadow:
        0 2px 0 0 var(--white) inset,
        0 -2px 0 0 var(--white) inset !important;
}

.datepicker :deep(.day.selected.is-row-start:not(.is-row-end) .day__cell) {
    border-radius: var(--border-up-left-bottom-rigth-radius-30) !important;
    box-shadow:
        2px 0 0 0 var(--white) inset,
        0 2px 0 0 var(--white) inset,
        0 -2px 0 0 var(--white) inset !important;
}

.datepicker :deep(.day.selected.is-row-end:not(.is-row-start) .day__cell) {
    border-radius: var(--border-up-left-bottom-left-radius-30) !important;
    box-shadow:
        -2px 0 0 0 var(--white) inset,
        0 2px 0 0 var(--white) inset,
        0 -2px 0 0 var(--white) inset !important;
}

.datepicker :deep(.day.selected.is-row-start.is-row-end .day__cell),
.datepicker :deep(.day.selected.range-start.range-end .day__cell) {
    border-radius: var(--border-radius-30) !important;
    box-shadow: 0 0 0 2px var(--white) inset !important;
}

.datepicker :deep(.day.today:not(.selected) .day__cell) {
    background-color: var(--red) !important;
    border-radius: var(--border-radius-30) !important;
    box-shadow: 0 0 0 2px var(--white);
    color: var(--white) !important;
}

.datepicker :deep(.day.today.selected .day__cell) {
    background-color: var(--red) !important;
    color: var(--white) !important;
}

.datepicker :deep(.day.today.selected.is-row-start:not(.is-row-end) .day__cell) {
    background-color: var(--red) !important;
    border-radius: var(--border-up-left-bottom-rigth-radius-30) !important;
    box-shadow:
        2px 0 0 0 var(--white) inset,
        0 2px 0 0 var(--white) inset,
        0 -2px 0 0 var(--white) inset !important;
}

.datepicker :deep(.day.today.selected.is-row-end:not(.is-row-start) .day__cell) {
    background-color: var(--red) !important;
    border-radius: var(--border-up-left-bottom-left-radius-30) !important;
    box-shadow:
        -2px 0 0 0 var(--white) inset,
        0 2px 0 0 var(--white) inset,
        0 -2px 0 0 var(--white) inset !important;
}

.datepicker :deep(.day.today.selected.is-row-start.is-row-end .day__cell),
.datepicker :deep(.day.today.selected.range-start.range-end .day__cell) {
    background-color: var(--red) !important;
    border-radius: var(--border-radius-30) !important;
    box-shadow: 0 0 0 2px var(--white) inset !important;
}

.datepicker :deep(.day.today.selected.is-row-intermediate .day__cell),
.datepicker :deep(.day.today.selected.intermediate:not(.is-row-start):not(.is-row-end) .day__cell) {
    background-color: var(--red) !important;
    border-radius: var(--border-radius-0) !important;
    box-shadow:
        0 2px 0 0 var(--white) inset,
        0 -2px 0 0 var(--white) inset !important;
}

@media (max-width: 1440px) {
    .date__picker__wraper {
        gap: var(--gap-12);
    }
}

@media (max-width: 1040px) {
    .tooltip {
        display: none;
    }

    :deep(.has-event)::after {
        width: 100%;
        border-radius: var(--border-radius-30);
    }

    .datepicker :deep(.day),
    .datepicker :deep(.day .day__cell) {
        width: 100%;
        border-radius: var(--border-radius-30);
    }
}

@media (max-width: 768px) {
    .datepicker :deep(.days) {
        justify-items: center;
    }

    .date__picker__wraper {
        gap: var(--gap-6);
    }

    .datepicker {
        padding: var(--padding-12);
        gap: var(--gap-12);
        border-radius: var(--border-radius-12);
    }

    .calendar-picker-panel {
        gap: var(--gap-12);
    }

    .header {
        font-size: 16px;
        gap: var(--gap-6);
    }

    .header-title button,
    .header-title span,
    .month-btn,
    .year-btn,
    .decade-title {
        font-size: 16px;
    }

    .date-picker-container {
        font-size: 14px;
    }

    .datepicker :deep(.days) {
        row-gap: 2px;
    }

    .datepicker :deep(.day),
    .datepicker :deep(.day .day__cell),
    .datepicker :deep(.weekday) {
        height: 38px;
    }

    .datepicker :deep(.day .day__cell) {
        height: 38px;
        width: 100%;
    }

    .datepicker :deep(.day .day__number) {
        font-size: 14px;
    }

    .datepicker :deep(.weekday) {
        font-size: 12px;
    }

    .months-grid,
    .years-grid {
        gap: var(--gap-6);
        padding: var(--padding-6) 0;
    }

    .month-cell,
    .year-cell {
        height: 40px;
        font-size: 14px;
        border-radius: var(--border-radius-12);
    }
}

@media (max-width: 420px) {
    :deep(.day) {
        width: 100% !important;
    }

    .datepicker :deep(.day) {
        height: 44px !important;
    }

    :deep(.day__cell) {
        width: 100% !important;
        height: 40px !important;
    }

    :deep(.has-event)::after {
        width: 33px !important;
        height: 33px !important;
    }
}

@media (max-width: 420px) {
    :deep(.day) {
        width: 100% !important;
    }

    .datepicker :deep(.day) {
        height: 33px !important;
    }

    .date__picker__wraper {
        gap: var(--gap-6);
    }

    .header {
        font-size: 17px;
        padding: 0;
    }

    :deep(.weekday),
    :deep(.day__cell) {
        font-size: 15px;
        width: 100% !important;
        height: 30px !important;
    }

    :deep(.has-event)::after {
        width: 26px !important;
        height: 26px !important;
    }

    .date-picker-container {
        padding: 0;
    }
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

/* Calendar header: inset like the calendar grid, segmented buttons with smooth width animation */
.datepicker :deep(.calendar-picker-panel) {
    gap: var(--gap-12);
}

.datepicker :deep(.calendar-picker-panel > .header) {
    display: flex !important;
    align-items: stretch !important;
    justify-content: stretch !important;
    width: 100% !important;
    margin: 0 !important;
    padding: 0 !important;
    gap: 0 !important;
    font-size: 18px !important;
}

.datepicker :deep(.calendar-picker-panel > .header .header-title),
.datepicker :deep(.calendar-picker-panel > .header > .f),
.datepicker :deep(.calendar-picker-panel > .header .tooltip-container) {
    display: contents !important;
}

.datepicker :deep(.calendar-picker-panel > .header button) {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    min-width: 0 !important;
    height: 46px !important;
    min-height: 46px !important;
    padding: 0 6px !important;
    border-radius: 0 !important;
    background: var(--white-mutted-2) !important;
    color: var(--white) !important;
    font-size: 18px !important;
    line-height: 1 !important;
    cursor: pointer;
    box-sizing: border-box !important;
    margin-left: 4px !important;
    transition:
        flex-grow var(--app-transition-speed) var(--motion-ease-standard),
        margin-left var(--app-transition-speed) var(--motion-ease-standard),
        padding var(--app-transition-speed) var(--motion-ease-standard),
        opacity var(--app-transition-speed) var(--motion-ease-standard),
        background-color var(--app-transition-speed) var(--motion-ease-standard) !important;
}

.datepicker :deep(.calendar-picker-panel > .header button:hover) {
    background: var(--white-mutted-4) !important;
}

.datepicker :deep(.calendar-picker-panel > .header .month-btn) {
    flex: 1.85 1 0 !important;
    margin-left: 0 !important;
    border-radius: var(--border-radius-30) 0 0 var(--border-radius-30) !important;
}

.datepicker :deep(.calendar-picker-panel > .header .year-btn) {
    flex: 1.25 1 0 !important;
}

.datepicker :deep(.calendar-picker-panel > .header .prev__btn) {
    flex: 0.95 1 0 !important;
    width: auto !important;
    height: 46px !important;
}

.datepicker :deep(.calendar-picker-panel > .header .next__btn) {
    flex: 1.15 1 0 !important;
    width: auto !important;
    height: 46px !important;
    border-radius: 0 var(--border-radius-30) var(--border-radius-30) 0 !important;
}

.datepicker :deep(.calendar-picker-panel > .header .reset__button) {
    flex: 0 0 0 !important;
    width: auto !important;
    min-width: 0 !important;
    height: 46px !important;
    margin-left: 0 !important;
    padding: 0 !important;
    opacity: 0 !important;
    visibility: hidden;
    overflow: hidden;
    pointer-events: none;
    border-radius: 0 !important;
    transition:
        flex-grow var(--app-transition-speed) var(--motion-ease-standard),
        margin-left var(--app-transition-speed) var(--motion-ease-standard),
        padding var(--app-transition-speed) var(--motion-ease-standard),
        opacity var(--app-transition-speed) var(--motion-ease-standard),
        visibility 0s linear var(--app-transition-speed),
        background-color var(--app-transition-speed) var(--motion-ease-standard) !important;
}

.datepicker :deep(.calendar-picker-panel > .header .reset__button--visible) {
    flex: 0.85 1 0 !important;
    margin-left: 4px !important;
    padding: 0 6px !important;
    opacity: 1 !important;
    visibility: visible;
    pointer-events: auto;
    transition:
        flex-grow var(--app-transition-speed) var(--motion-ease-standard),
        margin-left var(--app-transition-speed) var(--motion-ease-standard),
        padding var(--app-transition-speed) var(--motion-ease-standard),
        opacity var(--app-transition-speed) var(--motion-ease-standard),
        visibility 0s linear 0s,
        background-color var(--app-transition-speed) var(--motion-ease-standard) !important;
}

.datepicker.has-selection :deep(.calendar-picker-panel > .header .month-btn) {
    flex-grow: 1.55 !important;
}

.datepicker.has-selection :deep(.calendar-picker-panel > .header .year-btn) {
    flex-grow: 1.05 !important;
}

.datepicker.has-selection :deep(.calendar-picker-panel > .header .prev__btn) {
    flex-grow: 0.8 !important;
}

.datepicker.has-selection :deep(.calendar-picker-panel > .header .next__btn) {
    flex-grow: 0.95 !important;
}

/* Hover circle for numbers: soft fill, unlike the current-day circle */
.datepicker :deep(.day__cell::before) {
    content: '';
    position: absolute;
    width: 42px;
    height: 42px;
    left: 50%;
    top: 50%;
    transform: translate(-50%, -50%) scale(0.6);
    border-radius: var(--border-radius-100);
    background: var(--white-mutted-2);
    opacity: 0;
    pointer-events: none;
    z-index: 0;
    transition:
        opacity var(--motion-duration-fast) var(--motion-ease-standard),
        transform var(--motion-duration-fast) var(--motion-ease-standard);
}

.datepicker :deep(.day:not(.selected):not(.prev):not(.next):hover .day__cell::before) {
    opacity: 1;
    transform: translate(-50%, -50%) scale(1);
}

@media (max-width: 768px) {
    .datepicker :deep(.calendar-picker-panel > .header) {
        gap: 0 !important;
        font-size: 14px !important;
    }

    .datepicker :deep(.calendar-picker-panel > .header button) {
        margin-left: 3px !important;
    }

    .datepicker :deep(.calendar-picker-panel > .header .month-btn) {
        margin-left: 0 !important;
    }

    .datepicker :deep(.calendar-picker-panel > .header .reset__button) {
        margin-left: 0 !important;
    }

    .datepicker :deep(.calendar-picker-panel > .header .reset__button--visible) {
        margin-left: 3px !important;
    }

    .datepicker :deep(.calendar-picker-panel > .header button) {
        height: 38px !important;
        min-height: 38px !important;
        padding: 0 4px !important;
        font-size: 14px !important;
    }

    .datepicker :deep(.calendar-picker-panel > .header .prev__btn),
    .datepicker :deep(.calendar-picker-panel > .header .next__btn),
    .datepicker :deep(.calendar-picker-panel > .header .reset__button) {
        height: 38px !important;
    }

    .datepicker :deep(.calendar-picker-panel > .header .month-btn) {
        border-radius: var(--border-radius-12) 0 0 var(--border-radius-12) !important;
    }

    .datepicker :deep(.calendar-picker-panel > .header .next__btn) {
        border-radius: 0 var(--border-radius-12) var(--border-radius-12) 0 !important;
    }

    .datepicker :deep(.calendar-picker-panel > .header .reset__button--visible) {
        padding: 0 4px !important;
    }
}
</style>
