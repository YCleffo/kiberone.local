<script setup>
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue'
import AppScrollTrack from '@/shared/ui/display/AppScrollTrack.vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import { useBigCalendar } from './composables/useBigCalendar.js'
import BigCalendarScheduleView from './BigCalendarScheduleView.vue'
import { translateTaskType } from './bigCalendarUtils.js'

const props = defineProps({
    taskSource: { type: Object, required: true },
    actorId: { type: Number, default: null },
    fullscreen: Boolean,
    menuOpenRight: Boolean,
    datepickerVisible: Boolean,
    datepickerEnabled: Boolean,
    calendarViewMode: { type: String, default: 'calendar' },
    gridSize: { type: String, default: 'normal' },
    selectedDates: Array,
    filterCriteria: Array,
    activeMonth: {
        type: Date,
        default: null
    }
})

const emit = defineEmits(['month-change', 'delete-task', 'edit-task', 'add-task', 'view-task', 'notify', 'toggle-datepicker', 'update:calendarViewMode', 'update:gridSize'])

const calendarRef = ref(null)
const showGridSettings = ref(false)
const gridMenuStyle = {
    top: 'auto', bottom: 'calc(100% + 10px)', left: 'auto', right: '0',
    width: 'min(240px, 85vw)', padding: 'var(--padding-12)', zIndex: 120
}
const gridSizes = [
    { value: 'compact', label: 'Мелкая', width: 180, height: 128 },
    { value: 'normal', label: 'Средняя', width: 248, height: 208 },
    { value: 'large', label: 'Крупная', width: 292, height: 307 }
]
const gridSize = computed(() => gridSizes.find(size => size.value === props.gridSize) || gridSizes[1])
let calendarResizeObserver

const fitDayColumns = () => {
    const calendar = calendarRef.value
    if (!calendar?.clientWidth) return
    const style = getComputedStyle(calendar)
    const gap = parseFloat(style.columnGap) || 0
    const timeWidth = parseFloat(style.getPropertyValue('--cal-time-col-width'))
    const available = calendar.clientWidth - timeWidth - gap
    if (available <= 0) return
    const visibleDays = Math.max(1, Math.floor((available + gap) / (gridSize.value.width + gap)))
    const dayWidth = (available + gap) / visibleDays - gap
    calendar.style.setProperty('--cal-day-width', `${dayWidth}px`)
}

onMounted(() => {
    fitDayColumns()
    if (typeof ResizeObserver !== 'undefined') {
        calendarResizeObserver = new ResizeObserver(fitDayColumns)
        calendarResizeObserver.observe(calendarRef.value)
    }
})

onBeforeUnmount(() => calendarResizeObserver?.disconnect())
watch(gridSize, fitDayColumns, { flush: 'post' })

const {
    openViewTaskModal, isFloatingActionsReady, floatingActionsTarget, isFullscreen, isDragging,
    draggedTask, dragDimensions, startDragTimer, dragPreviewRef, datepickerOpen, isMenuOpenRight,
    isDatepickerOpen, isDatepickerToggle, handleWrapperContextMenu, hours, isScheduleView,
    datesToShow, timeZoneOffset, formatTime, formatDayName, formatDayNumber, formatMonthName,
    formatFullDate, formatTimeHint, shiftScheduleMonth, scheduleDays, scheduleEventsCount,
    scheduleRangeLabel, scrollToTimeCell, scrollToDateColumn, isToday, getTasksForDateAndHour,
    shouldShowPlaceholder, isBirthday, formattedDate
} = useBigCalendar({
    props, emit
})
</script>
<template>
    <div class="calendar-wrapper relative" :style="{ '--cal-cell-height': `${gridSize.height}px` }">
        <div v-show="!isScheduleView" class="calendar-grid-frame">
        <div
            ref="calendarRef"
            class="event-calendar relative scrollbar scrollbar--hidden"
            :class="[
                { full__screen: isFullscreen },
                { open__datepicker: !isDatepickerToggle && !isMenuOpenRight && !isFullscreen },
                { 'is-dragging': isDragging }
            ]"
        >
            <div class="time__bar__container">
                <div class="time__zone__header f faic fjcc">
                    <div
                        class="time__zone f faic fjcc g6 pointer"
                        title="Открыть календарь"
                        hint-u="Открыть календарь"
                        @click="datepickerOpen"
                    >
                        <AppIcon name="calendar" :size="20" color="currentColor" />
                        <span>UTC {{ timeZoneOffset }}</span>
                    </div>
                </div>
                <div class="settings__header f faic fjcc">
                    <transition name="k-scale">
                        <div
                            v-if="!isFullscreen"
                            class="settings__btn f faic fjcc pointer"
                            @click="datepickerOpen"
                        >
                            <AppIcon name="calendar" />
                        </div>
                    </transition>
                </div>
                <div class="time__bar">
                    <div
                        v-for="hour in hours"
                        :key="hour"
                        class="time__cell pointer"
                        :data-hour="hour"
                        :title="`Перейти к ${formatTimeHint(hour)}`"
                        :hint-u="`Перейти к ${formatTimeHint(hour)}`"
                        @click="scrollToTimeCell(hour)"
                    >
                        <span>{{ formatTime(hour) }}</span>
                    </div>
                </div>
            </div>
            <div class="f fdc relative event-calendar__content">
                <div class="day__header__container f">
                    <div
                        v-for="date in datesToShow"
                        :key="date"
                        class="day__header f faic fjcc g12 pointer"
                        :class="{ 'current-day': isToday(date) }"
                        :title="formatFullDate(date)"
                        :hint-u="`Перейти к ${formatFullDate(date)}`"
                        @click="scrollToDateColumn(date)"
                    >
                        <span class="day-name">{{ formatDayName(date) }}</span>
                        <span class="day-number">{{ formatDayNumber(date) }}</span>
                        <span class="day-name">{{ formatMonthName(date) }}</span>
                    </div>
                </div>
                <div class="task__container relative">
                    <div class="task">
                        <div
                            v-for="(date, dateIndex) in datesToShow"
                            :key="date"
                            class="task__wraper"
                        >
                            <div
                                v-for="hour in hours"
                                :key="hour"
                                class="card"
                                :data-date-index="dateIndex"
                                :data-hour-index="hour"
                                @contextmenu="handleWrapperContextMenu($event, date, hour)"
                            >
                                <div
                                    class="card__container__scroll f fdc g6 scrollbar"
                                >
                                    <TransitionGroup
                                        v-if="
                                            getTasksForDateAndHour(date, hour).length > 0 ||
                                            shouldShowPlaceholder(date, hour)
                                        "
                                        name="fade"
                                    >
                                        <div
                                            v-for="(task, index) in getTasksForDateAndHour(
                                                date,
                                                hour
                                            )"
                                            :key="
                                                task.id ??
                                                `task-${task.direction}-${task.date}-${task.time}-${task.description || index}`
                                            "
                                            :data-task-id="task.id"
                                            class="content"
                                            :class="{
                                                'dragging-original':
                                                    isDragging && draggedTask?.id === task.id
                                            }"
                                            @click="openViewTaskModal(task)"
                                            @mousedown.stop="startDragTimer($event, task)"
                                            @touchstart.stop="startDragTimer($event, task)"
                                        >
                                            <div :class="['content__header', 'f', 'g12']">
                                                <p>{{ translateTaskType(task.title) }}</p>
                                                <AppIcon
                                                    v-if="task.direction === 'task'"
                                                    name="task"
                                                    :size="25"
                                                    class="interactive-text"
                                                />
                                                <AppIcon
                                                    v-if="task.direction === 'happy'"
                                                    name="birthday"
                                                    :size="25"
                                                />
                                                <AppIcon
                                                    v-if="task.direction === 'note'"
                                                    name="note"
                                                    :size="25"
                                                />
                                            </div>
                                            <div
                                                class="content__body relative scrollbar"
                                                :class="{
                                                    'no-scroll':
                                                        getTasksForDateAndHour(date, hour).length >
                                                        3
                                                }"
                                            >
                                                <p>{{ task.description }}</p>
                                                <p v-if="isBirthday(task)">
                                                    Группа:
                                                    {{ task.group_name || 'Группа неуказана' }}
                                                    <br />Дата:
                                                    {{ formattedDate(task.date) || 'Дата' }}
                                                    <br />Исполняется:
                                                    {{
                                                        task.age ? task.age + ' лет' : 'Нет данных'
                                                    }}
                                                </p>
                                            </div>
                                        </div>
                                        <div
                                            v-if="shouldShowPlaceholder(date, hour)"
                                            key="dummy-placeholder"
                                            class="content dummy-placeholder"
                                            :style="{ height: dragDimensions.height + 'px' }"
                                        />
                                    </TransitionGroup>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <Teleport to="body">
                <div
                    v-if="isDragging && draggedTask"
                    ref="dragPreviewRef"
                    class="drag-preview content fixed"
                    :style="{
                        width: dragDimensions.width + 'px',
                        height: dragDimensions.height + 'px',
                        pointerEvents: 'none',
                        zIndex: 999999,
                        position: 'fixed',
                        left: 0,
                        top: 0
                    }"
                >
                    <div class="content__header f g12">
                        <p>{{ translateTaskType(draggedTask.title) }}</p>
                        <AppIcon
                            v-if="draggedTask.direction === 'task'"
                            name="task"
                            :size="25"
                            class="interactive-text"
                        />
                        <AppIcon
                            v-if="draggedTask.direction === 'happy'"
                            name="birthday"
                            :size="25"
                        />
                        <AppIcon v-if="draggedTask.direction === 'note'" name="note" :size="25" />
                    </div>
                    <div class="content__body scrollbar">
                        <p>{{ draggedTask.description }}</p>
                        <p v-if="isBirthday(draggedTask)">
                            Группа: {{ draggedTask.group_name || 'Группа не указана' }} <br />
                            Дата: {{ formattedDate(draggedTask.date) || 'Дата' }} <br />
                            Исполняется:
                            {{ draggedTask.age ? draggedTask.age + ' лет' : 'Нет данных' }}
                        </p>
                    </div>
                </div>
            </Teleport>
        </div>
        <AppScrollTrack class="calendar-track-y" :target="calendarRef" label="Вертикальная прокрутка календаря" />
        <AppScrollTrack class="calendar-track-x" :target="calendarRef" axis="horizontal" label="Горизонтальная прокрутка календаря" />
        </div>

        <BigCalendarScheduleView
            v-if="isScheduleView"
            :range-label="scheduleRangeLabel"
            :events-count="scheduleEventsCount"
            :days="scheduleDays"
            @previous-month="shiftScheduleMonth(-1)"
            @next-month="shiftScheduleMonth(1)"
            @open-task="openViewTaskModal"
        />

        <teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
            <AppDropdown
                v-if="!isScheduleView"
                v-model="showGridSettings"
                :menu-style="gridMenuStyle"
                class="calendar-grid-dropdown"
            >
                <template #header="{ isOpen }">
                    <AppButton class="floating-action-btn f faic fjcc pointer"
                        aria-label="Настройки сетки календаря"
                        hint-u="Настройки сетки календаря"
                        :aria-expanded="isOpen"
                    ><AppIcon name="settings" size="24" color="var(--white)" /></AppButton>
                </template>
                <AppButton v-for="size in gridSizes" :key="size.value" variant="outline" size="sm"
                    :class="{ active: size.value === gridSize.value }"
                    :aria-pressed="size.value === gridSize.value"
                    @click="emit('update:gridSize', size.value); showGridSettings = false"
                >{{ size.label }}</AppButton>
            </AppDropdown>
            <AppButton
                class="floating-action-btn f faic fjcc pointer"
                :class="[
                    { d__none__important: isMenuOpenRight },
                    { d__none__important: isDatepickerOpen }
                ]"
                :aria-label="isScheduleView ? 'Показать календарь' : 'Показать расписание'"
                :hint-u="isScheduleView ? 'Показать календарь' : 'Показать расписание'"
                @click="isScheduleView = !isScheduleView"
            >
                <AppIcon
                    :name="isScheduleView ? 'calendar' : 'list'"
                    size="24"
                    color="var(--white)"
                />
            </AppButton>
        </teleport>
    </div>
</template>
<style scoped src="./BigCalendar-scoped.css"></style>
