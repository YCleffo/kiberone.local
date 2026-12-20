<script setup>
import { ref, computed, watch } from 'vue'
import { useCalendarGrid } from '@/shared/ui/date-picker/composables/useCalendarGrid.js'
import CalendarPickerPanel from '@/shared/ui/date-picker/CalendarPickerPanel.vue'
import { getUiScale } from '@/shared/lib/uiScale.js'

const props = defineProps({
    tasks: { type: Array, default: () => [] },
    month: {
        type: Date,
        default: null
    },
    initialSelection: { type: Object, default: null }
})

const emit = defineEmits(['reset-dates', 'datesSelected', 'month-change', 'close'])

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

const tasks = computed(() => props.tasks)

const calendar = useCalendarGrid()
const { currentDate, dates } = calendar

const selectedDates = ref((props.initialSelection?.dates || []).map((date) => new Date(date)))
const startSelectionDate = ref(
    props.initialSelection?.startDate ? new Date(props.initialSelection.startDate) : null
)
const endSelectionDate = ref(
    props.initialSelection?.endDate ? new Date(props.initialSelection.endDate) : null
)

const isCurrentMonth = computed(() => {
    const today = new Date()
    return (
        currentDate.value.getFullYear() === today.getFullYear() &&
        currentDate.value.getMonth() === today.getMonth()
    )
})

const isResetVisible = computed(() => selectedDates.value.length > 0)

const resetButtonTitle = 'Сбросить выбранные даты'

const isRangeInCurrentMonth = computed(() => {
    if (selectedDates.value.length === 0) return false

    const now = new Date()

    return selectedDates.value.every(
        (date) => date.getFullYear() === now.getFullYear() && date.getMonth() === now.getMonth()
    )
})

const showTodayButton = computed(() => !isCurrentMonth.value && !isRangeInCurrentMonth.value)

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
        const zoom = getUiScale()
        const pageX = event.pageX / zoom
        const pageY = event.pageY / zoom
        const viewportWidth = window.innerWidth / zoom
        const viewportHeight = window.innerHeight / zoom
        let x = pageX + 15
        let y = pageY + 15

        if (x + 300 > viewportWidth) {
            x = pageX - 315
        }

        const estimatedHeight = Math.min(matchingEvents.length * 40, 300)
        if (y + estimatedHeight > viewportHeight + window.scrollY / zoom) {
            y = pageY - estimatedHeight - 15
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

const clearSelection = () => {
    selectedDates.value = []
    startSelectionDate.value = null
    endSelectionDate.value = null
    emit('reset-dates', [])
}

const resetSelection = () => {
    clearSelection()
    currentDate.value = new Date()
}

const selectDate = (dateObj) => {
    if (!startSelectionDate.value || endSelectionDate.value) {
        clearSelection()
        startSelectionDate.value = new Date(dateObj.date)
        selectedDates.value = [startSelectionDate.value]
    } else {
        endSelectionDate.value = new Date(dateObj.date)
        updateRoute()
    }

    emit('datesSelected', selectedDates.value, {
        startDate: startSelectionDate.value,
        endDate: endSelectionDate.value
    })
    if (endSelectionDate.value) emit('close')
}

const updateRoute = () => {
    if (startSelectionDate.value && endSelectionDate.value) {
        const start = new Date(Math.min(startSelectionDate.value, endSelectionDate.value))
        start.setHours(0, 0, 0, 0)
        const end = new Date(Math.max(startSelectionDate.value, endSelectionDate.value))
        end.setHours(23, 59, 59, 999)

        const range = []
        for (const date = new Date(start); date <= end; date.setDate(date.getDate() + 1)) {
            range.push(new Date(date))
        }
        selectedDates.value = range
    }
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
        const zoom = getUiScale()
        const pageX = event.pageX / zoom
        const pageY = event.pageY / zoom
        const viewportWidth = window.innerWidth / zoom
        const viewportHeight = window.innerHeight / zoom
        let x = pageX + 15
        let y = pageY + 15

        // Защита от вылета за правый край
        if (x + 300 > viewportWidth) {
            x = pageX - 315
        }

        // Защита от вылета за нижний край (примерная высота)
        const estimatedHeight = Math.min(matchingEvents.length * 40, 300)
        if (y + estimatedHeight > viewportHeight + window.scrollY / zoom) {
            y = pageY - estimatedHeight - 15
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
        const zoom = getUiScale()
        tooltip.value.x = event.pageX / zoom + 10
        tooltip.value.y = event.pageY / zoom + 10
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
    },
    { immediate: true }
)

</script>
<template>
    <div class="date__picker__wraper f fdc g12">
        <div class="datepicker f fdc u__s" :class="{ 'has-selection': selectedDates.length > 0 }">
            <CalendarPickerPanel
                :calendar="calendar"
                :is-selected="isSelected"
                :show-today="showTodayButton"
                :day-class="getDayClass"
                :day-style="getDayStyle"
                @select-date="selectDate"
                @day-mouseenter="showTooltip"
                @day-mouseleave="hideTooltip"
                @day-mousemove="(_, event) => moveTooltip(event)"
                @month-mouseenter="showMonthTooltip"
                @month-mouseleave="hideTooltip"
                @month-mousemove="(_, event) => moveTooltip(event)"
            >
                <template #actions>
                    <Transition name="header-btn">
                        <AppButton
                            v-if="isResetVisible"
                            @click="resetSelection"
                            class="reset__button reset__button--visible pointer"
                            :aria-label="resetButtonTitle"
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
                                    stroke="currentColor"
                                    stroke-width="1.5"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                />
                            </svg>
                        </AppButton>
                    </Transition>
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
<style scoped src="./CalendarDatePicker-scoped.css"></style>
