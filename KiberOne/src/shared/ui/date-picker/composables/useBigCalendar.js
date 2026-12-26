import { useCalendarDrag } from './useCalendarDrag.js'
import { ref, computed, nextTick, onMounted, onUnmounted, watch } from 'vue'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { getUiScale } from '@/shared/lib/uiScale.js'
import { getMotionScrollBehavior } from '@/shared/lib/motion.js'
import { cloneBigCalendarDate } from '../bigCalendarUtils.js'

export function useBigCalendar({ props, emit }) {
    const taskStore = props.taskSource
    const openViewTaskModal = (task) => emit('view-task', task)

    const isFullscreen = computed(() => props.fullscreen)

    const menuStore = useContextMenuStore()

    // Drag & Drop State
    const getDatesToShow = () => datesToShow.value

    const {
        isDragging,
        draggedTask,
        lastOriginalTask,
        dragDimensions,
        parseLocalDate,
        startDragTimer,
        dragPreviewRef,
        disposeDrag
    } = useCalendarDrag({
        props,
        emit,
        taskStore,
        getDatesToShow,
        getTasksForDateAndHour: (...args) => getTasksForDateAndHour(...args)
    })

    const datepickerOpen = () => {
        emit('toggle-datepicker')
    }

    const isDatepickerOpen = computed(() => props.datepickerVisible)
    const isDatepickerToggle = computed(() => props.datepickerEnabled)

    const deleteTask = (taskId) => emit('delete-task', taskId)
    const editTask = (task) => emit('edit-task', task)
    const openAddTaskModal = (date, hour) => emit('add-task', date, hour)

    const handleWrapperContextMenu = (event, date, hour) => {
        event.preventDefault()
        const cardElement = event.currentTarget
        const taskElement = cardElement.querySelector('.content')

        if (taskElement) {
            const taskId = taskElement.getAttribute('data-task-id')
            const task = getTasksForDateAndHour(date, hour).find((t) => t.id == taskId)

            menuStore.showMenu(event, [
                { label: 'Добавить мероприятие', action: () => openAddTaskModal(date, hour) },
                { label: 'Редактировать', action: () => editTask(task) },
                { label: 'Удалить', action: () => deleteTask(task) }
            ])
        } else {
            menuStore.showMenu(event, [
                { label: 'Добавить мероприятие', action: () => openAddTaskModal(date, hour) }
            ])
        }
    }

    const currentHour = ref(new Date().getHours())
    let lastUpdateDateString = new Date().toDateString()
    const hours = Array.from({ length: 24 }, (_, i) => i)

    let dataRefreshInterval = null
    let timeUpdateInterval = null
    const preventCalendarContextMenu = (event) => {
        event.preventDefault()
    }
    const hideCalendarMenu = () => {
        if (menuStore.isVisible) menuStore.hideMenu()
    }

    const localDates = ref([])

    const isScheduleView = computed({
        get: () => props.calendarViewMode === 'schedule',
        set: (value) => {
            emit('update:calendarViewMode', value ? 'schedule' : 'calendar')
        }
    })

    const resetDates = async () => {
        localDates.value = []

        const currentDate = new Date()
        const today = currentDate.getDay() === 0 ? 7 : currentDate.getDay()
        const startOfWeek = new Date(currentDate.setDate(currentDate.getDate() - (today - 1)))
        localDates.value = Array.from({ length: 7 }, (_, i) => {
            const date = new Date(startOfWeek)
            date.setDate(startOfWeek.getDate() + i)
            return date
        })

        await nextTick()

        highlightCurrentHour()
        scrollToCurrentTime()
    }

    watch(
        () => props.selectedDates,
        (newDates) => {
            if (newDates && newDates.length > 0) {
                localDates.value = newDates
            } else {
                resetDates()
            }
        },
        { immediate: true }
    )

    const datesToShow = computed(() => {
        return localDates.value.length > 0 ? localDates.value : resetDates()
    })

    const timeZoneOffset = computed(() => {
        const offsetMinutes = -new Date().getTimezoneOffset()
        const sign = offsetMinutes >= 0 ? '+' : '-'
        const hours = Math.floor(Math.abs(offsetMinutes) / 60)
        const minutes = Math.abs(offsetMinutes) % 60
        const minutesStr = minutes > 0 ? `:${minutes.toString().padStart(2, '0')}` : ''
        return `${sign}${hours}${minutesStr}`
    })

    const formatTime = (hour) => `${hour.toString().padStart(2, '0')}:00`
    const formatDayName = (date) => date.toLocaleDateString('ru-RU', { weekday: 'short' })
    const formatDayNumber = (date) => date.getDate()
    const formatMonthName = (date) =>
        date.toLocaleDateString('ru-RU', { month: 'short' }).replace('.', '')
    const formatFullDate = (date) =>
        date.toLocaleDateString('ru-RU', { day: 'numeric', month: 'long', year: 'numeric' })
    const formatTimeHint = (hour) => `${hour.toString().padStart(2, '0')}:00`

    const scheduleStart = ref(null)
    const scheduleEnd = ref(null)
    const scheduleMonthDate = ref(null)

    const cloneDateOnly = cloneBigCalendarDate

    const setScheduleMonth = (date) => {
        const anchor = date instanceof Date && !Number.isNaN(date.getTime()) ? date : new Date()
        const monthStart = new Date(anchor.getFullYear(), anchor.getMonth(), 1)
        scheduleMonthDate.value = monthStart
        scheduleStart.value = new Date(
            monthStart.getFullYear(),
            monthStart.getMonth(),
            1,
            0,
            0,
            0,
            0
        )
        scheduleEnd.value = new Date(
            monthStart.getFullYear(),
            monthStart.getMonth() + 1,
            0,
            23,
            59,
            59,
            999
        )
    }

    const emitMonthChange = (monthStart) => {
        const active = props.activeMonth
        if (
            active instanceof Date &&
            !Number.isNaN(active.getTime()) &&
            active.getFullYear() === monthStart.getFullYear() &&
            active.getMonth() === monthStart.getMonth()
        ) {
            return
        }
        emit('month-change', new Date(monthStart.getFullYear(), monthStart.getMonth(), 1))
    }

    const shiftScheduleMonth = (delta) => {
        const anchor = scheduleMonthDate.value || new Date()
        const nextMonth = new Date(anchor.getFullYear(), anchor.getMonth() + delta, 1)
        setScheduleMonth(nextMonth)
        emitMonthChange(nextMonth)
    }

    const capitalizeFirst = (value) =>
        value ? value.charAt(0).toUpperCase() + value.slice(1) : value

    const scheduleDays = computed(() => {
        if (!scheduleStart.value || !scheduleEnd.value) return []
        const filters = props.filterCriteria || []
        const byDate = new Map()
        for (const task of taskStore.tasks || []) {
            if (!task?.date) continue
            if (filters.length && !filters.includes(task.direction)) continue
            const date = cloneDateOnly(parseLocalDate(task.date))
            const time = date.getTime()
            if (time < scheduleStart.value.getTime() || time > scheduleEnd.value.getTime()) continue
            const key = date.toDateString()
            if (!byDate.has(key)) byDate.set(key, { date, tasks: [] })
            byDate.get(key).tasks.push(task)
        }
        return Array.from(byDate.values())
            .sort((a, b) => a.date - b.date)
            .map(({ date, tasks }) => ({
                date,
                key: date.toISOString(),
                weekday: capitalizeFirst(date.toLocaleDateString('ru-RU', { weekday: 'long' })),
                dayLabel: date.toLocaleDateString('ru-RU', { day: 'numeric', month: 'long' }),
                label: date.toLocaleDateString('ru-RU', {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long'
                }),
                isToday: isToday(date),
                tasks: tasks.sort((a, b) => (a.time || '').localeCompare(b.time || ''))
            }))
    })

    const scheduleEventsCount = computed(() =>
        scheduleDays.value.reduce((total, day) => total + day.tasks.length, 0)
    )

    const scheduleRangeLabel = computed(() => {
        if (!scheduleStart.value) return ''
        const start = scheduleStart.value
        const monthName = start.toLocaleDateString('ru-RU', { month: 'long' })
        return `${capitalizeFirst(monthName)} ${start.getFullYear()} г.`
    })

    const initScheduleRange = () => {
        const week = datesToShow.value.filter(Boolean)
        const activeMonth =
            props.activeMonth instanceof Date && !Number.isNaN(props.activeMonth.getTime())
                ? cloneDateOnly(props.activeMonth)
                : null
        const baseDate =
            activeMonth || (week[0] ? cloneDateOnly(week[0]) : cloneDateOnly(new Date()))
        setScheduleMonth(baseDate)
        emitMonthChange(baseDate)
    }

    watch(
        scheduleMonthDate,
        (month) => {
            if (!month) return
            taskStore.ensureBirthdayMonths([{ year: month.getFullYear(), month: month.getMonth() }])
        },
        { immediate: true }
    )

    watch(
        () => props.activeMonth,
        (month) => {
            if (!isScheduleView.value) return
            if (!(month instanceof Date) || Number.isNaN(month.getTime())) return
            const current = scheduleMonthDate.value
            if (
                current &&
                current.getFullYear() === month.getFullYear() &&
                current.getMonth() === month.getMonth()
            ) {
                return
            }
            setScheduleMonth(month)
        },
        { immediate: true }
    )

    watch(
        isScheduleView,
        (enabled) => {
            if (enabled) initScheduleRange()
        },
        { immediate: true }
    )

    watch(
        () => [props.selectedDates, props.filterCriteria],
        () => {
            if (isScheduleView.value) initScheduleRange()
        },
        { deep: true }
    )

    const scrollToTimeCell = (hour) => {
        const container = document.querySelector('.event-calendar')
        const cell = document.querySelector(`.time__cell[data-hour="${hour}"]`)
        if (!container || !cell) return
        isProgrammaticScroll = true
        const zoom = getUiScale()
        const containerRect = container.getBoundingClientRect()
        const cellRect = cell.getBoundingClientRect()
        const header = container.querySelector('.day__header__container')
        const targetTop = container.scrollTop + (cellRect.top - containerRect.top) / zoom - header.offsetHeight - 6
        container.scrollTo({ top: Math.max(0, targetTop), behavior: getMotionScrollBehavior() })
        clearTimeout(programmaticScrollTimer)
        programmaticScrollTimer = setTimeout(() => {
            isProgrammaticScroll = false
        }, 450)
    }

    const scrollToDateColumn = (date) => {
        const index = datesToShow.value.findIndex((item) => item === date)
        if (index < 0) return
        const container = document.querySelector('.event-calendar')
        const wrapper = document.querySelectorAll('.task__wraper')[index]
        if (!container || !wrapper) return
        const zoom = getUiScale()
        const containerRect = container.getBoundingClientRect()
        const wrapperRect = wrapper.getBoundingClientRect()
        const timeCol = container.querySelector('.time__bar__container')?.offsetWidth || 0
        const targetLeft =
            container.scrollLeft + (wrapperRect.left - containerRect.left) / zoom - timeCol - 6
        container.scrollTo({ left: Math.max(0, targetLeft), behavior: getMotionScrollBehavior() })
    }

    const isToday = (date) => {
        if (!date) return false
        const today = new Date()
        return (
            date.getDate() === today.getDate() &&
            date.getMonth() === today.getMonth() &&
            date.getFullYear() === today.getFullYear()
        )
    }

    const EMPTY_TASKS = []

    const tasksBySlot = computed(() => {
        const map = new Map()
        const filters = props.filterCriteria || []
        const tasks = taskStore.tasks || []

        for (const task of tasks) {
            if (!task || !task.date) continue
            const isTaskFiltered = filters.length === 0 || filters.includes(task.direction)
            if (!isTaskFiltered) continue

            const taskDate = parseLocalDate(task.date)
            if (!taskDate || Number.isNaN(taskDate.getTime())) continue
            const taskHour = parseInt((task.time || '00:00').split(':')[0])
            const key = `${taskDate.toDateString()}|${taskHour}`
            const bucket = map.get(key)
            if (bucket) {
                bucket.push(task)
            } else {
                map.set(key, [task])
            }
        }

        for (const bucket of map.values()) {
            bucket.sort((a, b) => (a.time || '').localeCompare(b.time || ''))
        }

        return map
    })

    const getTasksForDateAndHour = (date, hour) => {
        if (!date) return EMPTY_TASKS
        return tasksBySlot.value.get(`${date.toDateString()}|${hour}`) || EMPTY_TASKS
    }

    const shouldShowPlaceholder = (date, hour) => {
        if (!isDragging.value || !lastOriginalTask.value || !draggedTask.value) return false

        // Check if this slot is the original slot
        const originalDateObj = parseLocalDate(lastOriginalTask.value.date)
        const originalHour = parseInt((lastOriginalTask.value.time || '00:00').split(':')[0])

        const isOriginalSlot =
            originalDateObj.toDateString() === date.toDateString() && originalHour === hour
        if (!isOriginalSlot) return false

        // Check if dragged task has moved to a DIFFERENT slot
        const currentDateObj = parseLocalDate(draggedTask.value.date)
        const currentHour = parseInt((draggedTask.value.time || '00:00').split(':')[0])

        const isCurrentlyInOriginalSlot =
            currentDateObj.toDateString() === originalDateObj.toDateString() &&
            currentHour === originalHour

        return !isCurrentlyInOriginalSlot
    }

    const isBirthday = (task) => {
        if (!task) return false
        return task.direction === 'happy' || task.title === 'happy'
    }

    const highlightCurrentHour = () => {
        const timeCells = document.querySelectorAll('.time__cell')
        timeCells.forEach((cell) => {
            if (cell.textContent.trim().startsWith(currentHour.value.toString().padStart(2, '0'))) {
                cell.classList.add('current-hour')
            } else {
                cell.classList.remove('current-hour')
            }
        })
    }

    let isProgrammaticScroll = false
    let programmaticScrollTimer = null

    const isAwayFromCurrentTime = ref(false)

    const CURRENT_TIME_SAFE_ZONE = 120
    const FLOATING_ACTIONS_HIDE_DELAY = 2500
    const FLOATING_ACTIONS_ACTIVITY_EVENT = 'app-floating-actions:activity'

    const getCalendarContainer = () => document.querySelector('.event-calendar')

    const getCurrentTimeTarget = () => {
        const container = getCalendarContainer()
        if (!container) return null

        const currentHourElement = container.querySelector('.time__cell.current-hour')

        const currentDateElement = container.querySelector('.day__header.current-day')

        if (!currentHourElement || !currentDateElement) return null

        const timeWidth = container.querySelector('.time__bar__container').offsetWidth
        const headerHeight = currentDateElement.offsetHeight
        return {
            container,
            targetTop: Math.max(0, Math.min(container.scrollHeight - container.clientHeight,
                currentHourElement.offsetTop -
                container.clientHeight / 2 +
                currentHourElement.clientHeight / 2 - headerHeight / 2)),
            targetLeft: Math.max(0, Math.min(container.scrollWidth - container.clientWidth,
                currentDateElement.offsetLeft - (container.clientWidth - timeWidth) / 2 +
                currentDateElement.clientWidth / 2))
        }
    }

    const updateAwayFromCurrentTime = () => {
        const target = getCurrentTimeTarget()
        if (!target) {
            isAwayFromCurrentTime.value = false
            return false
        }

        const diffTop = Math.abs(target.container.scrollTop - target.targetTop)
        const diffLeft = Math.abs(target.container.scrollLeft - target.targetLeft)
        const away = diffTop > CURRENT_TIME_SAFE_ZONE || diffLeft > CURRENT_TIME_SAFE_ZONE

        isAwayFromCurrentTime.value = away
        return away
    }

    const wakeFloatingActions = () => {
        window.dispatchEvent(
            new CustomEvent(FLOATING_ACTIONS_ACTIVITY_EVENT, {
                detail: {
                    hideDelay: FLOATING_ACTIONS_HIDE_DELAY
                }
            })
        )
    }

    let userScrollRaf = null

    const handleUserScroll = () => {
        if (userScrollRaf !== null) return
        userScrollRaf = requestAnimationFrame(() => {
            userScrollRaf = null

            if (isProgrammaticScroll) return

            const away = updateAwayFromCurrentTime()

            if (away) {
                setFloatingActionsPinned(true)
            } else {
                setFloatingActionsPinned(false)
            }
        })
    }

    const handleScrollIntent = () => {
        if (isProgrammaticScroll) {
            isProgrammaticScroll = false
            clearTimeout(programmaticScrollTimer)
        }
        wakeFloatingActions()
    }

    const handleCalendarKeydown = (event) => {
        const scrollKeys = new Set([
            'ArrowUp',
            'ArrowDown',
            'ArrowLeft',
            'ArrowRight',
            'PageUp',
            'PageDown',
            'Home',
            'End',
            ' ',
            'Spacebar'
        ])

        if (!scrollKeys.has(event.key)) return

        const calendar = getCalendarContainer()
        if (!calendar) return

        const target = event.target
        const isInsideCalendar = target instanceof HTMLElement && calendar.contains(target)
        const isBodyScroll = target === document.body || target === document.documentElement

        if (isInsideCalendar || isBodyScroll) {
            handleScrollIntent()
        }
    }

    const scrollToCurrentTime = () => {
        const target = getCurrentTimeTarget()

        if (!target) return

        setFloatingActionsPinned(false)

        isProgrammaticScroll = true

        if (programmaticScrollTimer) {
            clearTimeout(programmaticScrollTimer)
            programmaticScrollTimer = null
        }

        const container = target.container

        let finished = false

        const finishProgrammaticScroll = () => {
            if (finished) return

            finished = true

            isProgrammaticScroll = false

            container.removeEventListener('scrollend', finishProgrammaticScroll)

            if (programmaticScrollTimer) {
                clearTimeout(programmaticScrollTimer)
                programmaticScrollTimer = null
            }

            updateAwayFromCurrentTime()
        }

        container.addEventListener('scrollend', finishProgrammaticScroll, { once: true })

        container.scrollTo({
            top: target.targetTop,
            left: target.targetLeft,
            behavior: getMotionScrollBehavior()
        })

        programmaticScrollTimer = setTimeout(finishProgrammaticScroll, 1200)
    }

    let lastPinnedState = null
    const setFloatingActionsPinned = (pinned) => {
        if (lastPinnedState === pinned) return
        lastPinnedState = pinned
        window.dispatchEvent(
            new CustomEvent('app-floating-actions:pin', {
                detail: { pinned }
            })
        )
    }

    const formattedDate = (birthdate) => {
        if (birthdate) {
            const date = parseLocalDate(birthdate)
            return date.toLocaleDateString('ru-RU', {
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            })
        }
        return null
    }

    onMounted(() => {
        const container = document.querySelector('.event-calendar')
        if (container) {
            container.addEventListener('scroll', handleUserScroll, { passive: true })
            container.addEventListener('wheel', handleScrollIntent, { passive: true })
            container.addEventListener('touchmove', handleScrollIntent, { passive: true })
            container.addEventListener('pointerdown', handleScrollIntent, { passive: true })
        }

        window.addEventListener('keydown', handleCalendarKeydown)
    })

    onUnmounted(() => {
        const container = document.querySelector('.event-calendar')
        if (container) {
            container.removeEventListener('scroll', handleUserScroll)
            container.removeEventListener('wheel', handleScrollIntent)
            container.removeEventListener('touchmove', handleScrollIntent)
            container.removeEventListener('pointerdown', handleScrollIntent)
        }

        window.removeEventListener('keydown', handleCalendarKeydown)
        clearTimeout(programmaticScrollTimer)
        if (userScrollRaf !== null) cancelAnimationFrame(userScrollRaf)
    })

    onMounted(() => {
        const calendar = document.querySelector('.event-calendar')
        if (calendar) {
            calendar.addEventListener('contextmenu', preventCalendarContextMenu)
            calendar.addEventListener('scroll', hideCalendarMenu)
            calendar.addEventListener('wheel', hideCalendarMenu)
            calendar.addEventListener('touchmove', hideCalendarMenu)
        }
    })

    onUnmounted(() => {
        const calendar = document.querySelector('.event-calendar')
        if (calendar) {
            calendar.removeEventListener('contextmenu', preventCalendarContextMenu)
            calendar.removeEventListener('scroll', hideCalendarMenu)
            calendar.removeEventListener('wheel', hideCalendarMenu)
            calendar.removeEventListener('touchmove', hideCalendarMenu)
        }
    })

    onMounted(async () => {
        taskStore.loadTasks()
        resetDates()
        highlightCurrentHour()
        scrollToCurrentTime()

        // Фоновое обновление задач каждые 5 минут
        dataRefreshInterval = setInterval(
            () => {
                taskStore.loadTasks(true)
            },
            5 * 60 * 1000
        )

        // Обновление времени и сетки каждую минуту
        timeUpdateInterval = setInterval(() => {
            const now = new Date()
            const hour = now.getHours()
            const dateStr = now.toDateString()

            // Если сменился час — обновляем подсветку
            if (hour !== currentHour.value) {
                currentHour.value = hour
                highlightCurrentHour()

                // Если пользователь не ушел далеко от центра, плавно подтягиваем скролл
                if (!isAwayFromCurrentTime.value) {
                    scrollToCurrentTime()
                }
            }

            // Если наступила полночь — пересчитываем даты недели
            if (lastUpdateDateString !== dateStr) {
                lastUpdateDateString = dateStr
                resetDates()
            }
        }, 60 * 1000)
    })

    onUnmounted(() => {
        clearInterval(dataRefreshInterval)
        clearInterval(timeUpdateInterval)
        disposeDrag()
        if (userScrollRaf !== null) {
            cancelAnimationFrame(userScrollRaf)
            userScrollRaf = null
        }
    })

    return {
        openViewTaskModal,
        isFullscreen,
        isDragging,
        draggedTask,
        dragDimensions,
        startDragTimer,
        dragPreviewRef,
        datepickerOpen,
        isDatepickerOpen,
        isDatepickerToggle,
        handleWrapperContextMenu,
        hours,
        isScheduleView,
        datesToShow,
        timeZoneOffset,
        formatTime,
        formatDayName,
        formatDayNumber,
        formatMonthName,
        formatFullDate,
        formatTimeHint,
        shiftScheduleMonth,
        scheduleDays,
        scheduleEventsCount,
        scheduleRangeLabel,
        scrollToTimeCell,
        scrollToDateColumn,
        isToday,
        getTasksForDateAndHour,
        shouldShowPlaceholder,
        isBirthday,
        formattedDate
    }
}
