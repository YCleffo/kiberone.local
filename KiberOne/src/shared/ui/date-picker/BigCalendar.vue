<script setup>
import { ref, computed, nextTick, onMounted, onUnmounted, watch } from 'vue'
import { useTaskStore } from '@/features/staff/stores/taskStore.js'
import ViewTask from '@/features/staff/components/ViewTask.vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import TaskForm from '@/features/staff/forms/TaskForm.vue'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'

const modalStore = useModalStore()
const userStore = useUserStore()
const toastStore = useToastStore()
const { isFloatingActionsReady, floatingActionsTarget } = useFloatingActionsTarget()

const isFullscreen = computed(() => modalStore.isFullScreen)

const menuStore = useContextMenuStore()

const errorModalStore = useErrorModalStore()
const taskStore = useTaskStore()

// Drag & Drop State
const isDragging = ref(false)
const draggedTask = ref(null)
const dragPosition = ref({ x: 0, y: 0 })
const dragOffset = ref({ x: 0, y: 0 })
const longPressTimer = ref(null)
const lastOriginalTask = ref(null)
const dragDimensions = ref({ width: 0, height: 0 })
let lastSwapTime = 0

const parseLocalDate = (dateStr) => {
    if (!dateStr) return new Date()
    if (dateStr instanceof Date) return dateStr
    const parts = dateStr.includes('.') ? dateStr.split('.') : dateStr.split('-')
    let year, month, day
    if (dateStr.includes('.')) {
        // DD.MM.YYYY
        day = parseInt(parts[0], 10)
        month = parseInt(parts[1], 10) - 1
        year = parseInt(parts[2], 10)
    } else {
        // YYYY-MM-DD
        year = parseInt(parts[0], 10)
        month = parseInt(parts[1], 10) - 1
        day = parseInt(parts[2], 10)
    }
    return new Date(year, month, day)
}

// Helper to get coordinates for both Mouse and Touch
const getEventCoordinates = (event) => {
    if (event.touches && event.touches.length > 0) {
        return { x: event.touches[0].clientX, y: event.touches[0].clientY }
    } else if (event.changedTouches && event.changedTouches.length > 0) {
        return { x: event.changedTouches[0].clientX, y: event.changedTouches[0].clientY }
    }
    return { x: event.clientX, y: event.clientY }
}

const startDragTimer = (event, task) => {
    if (event.type === 'mousedown' && event.button !== 0) return

    // Мгновенно блокируем скролл на мобилках, чтобы не начался скролл во время ожидания
    if (event.type === 'touchstart') {
        document.documentElement.style.touchAction = 'none'
    }

    const { x: startX, y: startY } = getEventCoordinates(event)
    const target = event.currentTarget

    longPressTimer.value = setTimeout(() => {
        initDrag(startX, startY, target, task)
    }, 400) // 400ms - золотая середина для лонг-пресса

    window.addEventListener('mouseup', cancelDragTimer)
    window.addEventListener('touchend', cancelDragTimer)
}

const cancelDragTimer = () => {
    if (longPressTimer.value) {
        clearTimeout(longPressTimer.value)
        longPressTimer.value = null
    }
    // Если драг не начался, возвращаем touch-action
    if (!isDragging.value) {
        document.documentElement.style.touchAction = ''
    }
    window.removeEventListener('mouseup', cancelDragTimer)
    window.removeEventListener('touchend', cancelDragTimer)
}

const initDrag = (startX, startY, target, task) => {
    isDragging.value = true
    draggedTask.value = task

    const taskDate = parseLocalDate(task.date)
    const tasksInSlot = getTasksForDateAndHour(
        taskDate,
        parseInt((task.time || '00:00').split(':')[0])
    )
    const originalIndexInSlot = tasksInSlot.findIndex((t) => t.id === task.id)

    const fullSnapshot = JSON.parse(JSON.stringify(taskStore.tasks))

    lastOriginalTask.value = {
        ...JSON.parse(JSON.stringify(task)),
        originalIndexInSlot,
        fullSnapshot
    }

    const rect = target.getBoundingClientRect()
    dragDimensions.value = {
        width: rect.width,
        height: rect.height
    }

    dragOffset.value = {
        x: rect.width / 2,
        y: rect.height / 2
    }

    dragPosition.value = {
        x: startX - dragOffset.value.x,
        y: startY - dragOffset.value.y
    }

    targetX = dragPosition.value.x
    targetY = dragPosition.value.y

    // Мгновенно ставим начальную позицию, чтобы не было прыжка в 0,0
    nextTick(() => {
        if (dragPreviewRef.value) {
            dragPreviewRef.value.style.transform = `translate3d(${dragPosition.value.x}px, ${dragPosition.value.y}px, 0)`
        }
    })

    cachedCalendarRect = getAutoScrollRect()

    window.addEventListener('mousemove', onDragMove)
    window.addEventListener('mouseup', onDragEnd)
    window.addEventListener('touchmove', onDragMove, { passive: false })
    window.addEventListener('touchend', onDragEnd)
    window.addEventListener('blur', handleBlur)

    // Запускаем плавный цикл отрисовки (только для автоскролла)
    startRenderLoop()

    document.body.style.overflow = 'hidden'
    document.documentElement.style.overflow = 'hidden'
    document.documentElement.style.touchAction = 'none'
    document.body.style.touchAction = 'none'
}

const dragPreviewRef = ref(null)
let scrollRaf = null
let scrollAcceleration = 1
let lastEventCoords = { x: 0, y: 0 }
const AUTO_SCROLL_SPEED = 25
const AUTO_SCROLL_ACCEL_STEP = 0.08
const AUTO_SCROLL_ACCEL_MAX = 4

let cachedCalendarRect = null

const getAutoScrollRect = () => {
    if (cachedCalendarRect) return cachedCalendarRect

    const calendar = document.querySelector('.event-calendar')
    if (calendar) {
        return calendar.getBoundingClientRect()
    }

    return {
        left: 0,
        top: 0,
        right: window.innerWidth,
        bottom: window.innerHeight,
        width: window.innerWidth,
        height: window.innerHeight
    }
}

const getEdgeThreshold = (size) => {
    return size * 0.5
}

const getAxisVelocity = (position, min, max, threshold) => {
    if (position <= min + threshold) {
        const ratio = Math.min(1, Math.max(0, (min + threshold - position) / threshold))
        // Степень 2.5 для максимально мягкого и медленного старта
        return -AUTO_SCROLL_SPEED * Math.pow(ratio, 2.5)
    }
    if (position >= max - threshold) {
        const ratio = Math.min(1, Math.max(0, (position - (max - threshold)) / threshold))
        return AUTO_SCROLL_SPEED * Math.pow(ratio, 2.5)
    }
    return 0
}

const handleAutoScroll = (event) => {
    const coords = getEventCoordinates(event)
    lastEventCoords = coords

    if (!isDragging.value) return

    const { x, y } = coords
    const rect = getAutoScrollRect()

    // Определяем пороги (thresholds).
    // На ПК (mousemove) делаем их чуть меньше для точности, на мобилках чуть больше.
    const isTouch = event.type.startsWith('touch')
    const thresholdX = getEdgeThreshold(rect.width) * (isTouch ? 1 : 0.8)
    const thresholdY = getEdgeThreshold(rect.height) * (isTouch ? 1 : 0.8)

    const isAtEdge =
        x <= rect.left + thresholdX ||
        x >= rect.right - thresholdX ||
        y <= rect.top + thresholdY ||
        y >= rect.bottom - thresholdY

    if (isAtEdge) {
        if (!scrollRaf) {
            let lastVx = 0
            let lastVy = 0

            const runScroll = () => {
                if (!isDragging.value) {
                    scrollRaf = null
                    return
                }

                const tx = lastEventCoords.x
                const ty = lastEventCoords.y
                const currentRect = getAutoScrollRect()
                const currentThresholdX = getEdgeThreshold(currentRect.width) * (isTouch ? 1 : 0.8)
                const currentThresholdY = getEdgeThreshold(currentRect.height) * (isTouch ? 1 : 0.8)

                const vx = getAxisVelocity(
                    tx,
                    currentRect.left,
                    currentRect.right,
                    currentThresholdX
                )
                const vy = getAxisVelocity(
                    ty,
                    currentRect.top,
                    currentRect.bottom,
                    currentThresholdY
                )

                if (vx !== 0 || vy !== 0) {
                    // Если направление сменилось на противоположное, сбрасываем ускорение
                    if (
                        (vx > 0 && lastVx < 0) ||
                        (vx < 0 && lastVx > 0) ||
                        (vy > 0 && lastVy < 0) ||
                        (vy < 0 && lastVy > 0)
                    ) {
                        scrollAcceleration = 1
                    }

                    lastVx = vx
                    lastVy = vy

                    scrollAcceleration = Math.min(
                        scrollAcceleration + AUTO_SCROLL_ACCEL_STEP,
                        AUTO_SCROLL_ACCEL_MAX
                    )

                    const sx = vx * scrollAcceleration
                    const sy = vy * scrollAcceleration

                    const calendar = document.querySelector('.event-calendar')
                    let scrolledX = 0
                    let scrolledY = 0

                    if (calendar) {
                        const beforeTop = calendar.scrollTop
                        const beforeLeft = calendar.scrollLeft

                        calendar.scrollTop += sy
                        calendar.scrollLeft += sx

                        scrolledY = calendar.scrollTop - beforeTop
                        scrolledX = calendar.scrollLeft - beforeLeft
                    }

                    if (!calendar || (Math.abs(scrolledX) < 0.1 && Math.abs(scrolledY) < 0.1)) {
                        window.scrollBy(sx, sy)
                    }

                    checkSwap(lastEventCoords.x, lastEventCoords.y)
                    scrollRaf = requestAnimationFrame(runScroll)
                } else {
                    scrollAcceleration = 1
                    scrollRaf = null
                }
            }
            scrollRaf = requestAnimationFrame(runScroll)
        }
    } else {
        if (scrollRaf) {
            cancelAnimationFrame(scrollRaf)
            scrollRaf = null
        }
        scrollAcceleration = 1
    }
}

// --- DRAG ENGINE (rAF) ---
let renderRaf = null
let targetX = 0
let targetY = 0

const startRenderLoop = () => {
    if (renderRaf) return

    const loop = () => {
        if (!isDragging.value) {
            renderRaf = null
            return
        }

        // В цикле теперь только автоскролл, позиция обновляется в onDragMove
        renderRaf = requestAnimationFrame(loop)
    }
    renderRaf = requestAnimationFrame(loop)
}

// Выделенная функция проверки свопа — используется и в onDragMove, и в runScroll
const checkSwap = (clientX, clientY) => {
    if (!draggedTask.value) return

    const now = Date.now()
    if (now - lastSwapTime < 150) return

    const elementsAtPoint = document.elementsFromPoint(clientX, clientY)
    const targetTaskElement = elementsAtPoint.find(
        (el) =>
            el.classList.contains('content') &&
            !el.classList.contains('drag-preview') &&
            el.getAttribute('data-task-id') !== draggedTask.value.id.toString()
    )

    if (targetTaskElement) {
        const targetId = targetTaskElement.getAttribute('data-task-id')
        const targetTask = taskStore.tasks.find((t) => t.id == targetId)

        if (targetTask && targetTask.id !== draggedTask.value.id) {
            const currentHourStr = (draggedTask.value.time || '00:00').split(':')[0]
            const targetHourStr = (targetTask.time || '00:00').split(':')[0]

            if (currentHourStr === targetHourStr && targetTask.date === draggedTask.value.date) {
                const tasksInSlot = getTasksForDateAndHour(
                    parseLocalDate(targetTask.date),
                    parseInt(targetHourStr)
                )

                const oldIndex = tasksInSlot.findIndex((t) => t.id === draggedTask.value.id)
                const newIndex = tasksInSlot.findIndex((t) => t.id === targetTask.id)

                if (newIndex !== -1 && oldIndex !== newIndex) {
                    const rect = targetTaskElement.getBoundingClientRect()
                    const midpoint = rect.top + rect.height / 2

                    const shouldSwap =
                        (newIndex > oldIndex && clientY > midpoint) ||
                        (newIndex < oldIndex && clientY < midpoint)

                    if (shouldSwap) {
                        const tempTime = draggedTask.value.time
                        draggedTask.value.time = targetTask.time
                        targetTask.time = tempTime
                        lastSwapTime = now
                    }
                }
            }
        }
    }
}

const onDragMove = (event) => {
    if (!isDragging.value) return

    if (event.type === 'mousemove' && event.buttons === 0) {
        handleBlur()
        return
    }

    if (event.type === 'touchmove' && event.cancelable) event.preventDefault()

    const { x: clientX, y: clientY } = getEventCoordinates(event)

    // Базовые координаты (целевые)
    const tx = clientX - dragOffset.value.x
    const ty = clientY - dragOffset.value.y

    // --- COLLISION & CLAMPING ---
    const margin = 15
    const screenW = window.innerWidth
    const screenH = window.innerHeight

    targetX = Math.max(margin, Math.min(tx, screenW - dragDimensions.value.width - margin))
    targetY = Math.max(margin, Math.min(ty, screenH - dragDimensions.value.height - margin))

    // МГНОВЕННОЕ ОБНОВЛЕНИЕ СТИЛЯ (БЕЗ Vue Reactivity)
    if (dragPreviewRef.value) {
        dragPreviewRef.value.style.transform = `translate3d(${targetX}px, ${targetY}px, 0)`
    }

    // handleAutoScroll теперь использует закэшированный рект
    handleAutoScroll(event)

    // Живое раздвигание блоков
    checkSwap(clientX, clientY)
}

const normalizeTime = (timeStr) => {
    if (!timeStr) return ''
    return timeStr.substring(0, 5) // Оставляем только HH:mm
}

// Универсальный конвертер даты для бэкенда (всегда DD.MM.YYYY)
const ensureBackend_dateFormat = (dateVal) => {
    if (!dateVal) return ''
    const date = parseLocalDate(dateVal)
    if (isNaN(date.getTime())) return dateVal // Если совсем всё плохо, возвращаем как есть

    const day = date.getDate().toString().padStart(2, '0')
    const month = (date.getMonth() + 1).toString().padStart(2, '0')
    const year = date.getFullYear()
    return `${day}.${month}.${year}`
}

const onDragEnd = async (event) => {
    if (!isDragging.value) return

    const { x, y } = getEventCoordinates(event)

    if (scrollRaf) {
        cancelAnimationFrame(scrollRaf)
        scrollRaf = null
    }

    const elementsAtPoint = document.elementsFromPoint(x, y)

    const targetEl = elementsAtPoint.find(
        (el) =>
            el.classList.contains('card') ||
            el.classList.contains('card__container__scroll') ||
            (el.classList.contains('content') && !el.classList.contains('drag-preview'))
    )

    if (targetEl) {
        const card = targetEl.classList.contains('card') ? targetEl : targetEl.closest('.card')

        if (card) {
            const dateIndex = parseInt(card.getAttribute('data-date-index'))
            const hourIndex = parseInt(card.getAttribute('data-hour-index'))

            const newDate = datesToShow.value[dateIndex]
            const newHour = hourIndex

            const formattedDate = ensureBackend_dateFormat(newDate)

            const originalDate = ensureBackend_dateFormat(lastOriginalTask.value.date)
            const originalHour = parseInt((lastOriginalTask.value.time || '00:00').split(':')[0])
            const isDifferentSlot = originalDate !== formattedDate || originalHour !== newHour

            if (isDifferentSlot) {
                // Только если сменили слот (день/час), ставим временное время,
                // чтобы задача попала в новый список при расчете
                draggedTask.value.date = formattedDate
                draggedTask.value.time = `${newHour.toString().padStart(2, '0')}:59:59`
            }

            const tasksInSlot = getTasksForDateAndHour(newDate, newHour)
            let hasChanges = false

            for (let i = 0; i < tasksInSlot.length; i++) {
                const slotTask = tasksInSlot[i]

                // Пропускаем дни рождения или задачи без ID (они виртуальные)
                if (!slotTask.id || slotTask.direction === 'happy') continue

                const minutes = i.toString().padStart(2, '0')
                const newTime = `${newHour.toString().padStart(2, '0')}:${minutes}:00`

                // Сравниваем время через нормализацию (только HH:mm) и дату
                const currentTDate = ensureBackend_dateFormat(slotTask.date)
                const isDateSame = currentTDate === formattedDate
                const isTimeSame = normalizeTime(slotTask.time) === normalizeTime(newTime)

                if (isDateSame && isTimeSame) {
                    continue
                }

                hasChanges = true

                await taskStore.updateTask(
                    {
                        direction: slotTask.direction,
                        title: slotTask.title,
                        description: slotTask.description,
                        time: newTime,
                        date: formattedDate,
                        admin_id: userStore.user.id
                    },
                    slotTask.id
                )

                slotTask.time = newTime
                slotTask.date = formattedDate
                await new Promise((resolve) => setTimeout(resolve, 50))
            }

            if (hasChanges) {
                const originalDate = ensureBackend_dateFormat(lastOriginalTask.value.date)
                const isDateChanged = originalDate !== formattedDate

                toastStore.addToast({
                    groupKey: 'calendar-drag',
                    message: isDateChanged
                        ? `Перенесено на ${formattedDate}`
                        : 'Порядок задач обновлен',
                    formatMessage: (count) => {
                        const extra = Math.max(0, count - 1)
                        const suffix = extra > 0 ? ` (+${extra})` : ''
                        const baseMsg = isDateChanged
                            ? `Перенесено на ${formattedDate}`
                            : 'Порядок задач обновлен'
                        return `${baseMsg}${suffix}`
                    },
                    undoAction: async () => {
                        const snapshot = lastOriginalTask.value.fullSnapshot
                        if (!snapshot) return

                        for (const oldTask of snapshot) {
                            if (!oldTask.id || oldTask.direction === 'happy') continue

                            const currentTask = taskStore.tasks.find((t) => t.id === oldTask.id)
                            if (currentTask) {
                                const currentTDate = ensureBackend_dateFormat(currentTask.date)
                                const oldTDate = ensureBackend_dateFormat(oldTask.date)

                                if (
                                    currentTDate !== oldTDate ||
                                    currentTask.time !== oldTask.time
                                ) {
                                    await taskStore.updateTask(
                                        {
                                            direction: oldTask.direction,
                                            title: oldTask.title,
                                            description: oldTask.description,
                                            time: oldTask.time,
                                            date: oldTDate,
                                            admin_id: userStore.user.id
                                        },
                                        oldTask.id
                                    )
                                }
                            }
                        }
                        taskStore.loadTasks(true)
                    },
                    duration: 2500
                })
            }
        }
    }

    isDragging.value = false
    draggedTask.value = null
    document.body.style.overflow = ''
    document.documentElement.style.overflow = ''
    document.documentElement.style.touchAction = ''
    document.body.style.touchAction = ''

    scrollAcceleration = 1
    cachedCalendarRect = null

    window.removeEventListener('mousemove', onDragMove)
    window.removeEventListener('mouseup', onDragEnd)
    window.removeEventListener('touchmove', onDragMove)
    window.removeEventListener('touchend', onDragEnd)
    window.removeEventListener('blur', handleBlur)
}

function handleBlur() {
    if (!isDragging.value) return

    if (lastOriginalTask.value && lastOriginalTask.value.fullSnapshot) {
        taskStore.tasks = JSON.parse(JSON.stringify(lastOriginalTask.value.fullSnapshot))
    }

    isDragging.value = false
    draggedTask.value = null

    if (scrollRaf) {
        cancelAnimationFrame(scrollRaf)
        scrollRaf = null
    }

    document.body.style.overflow = ''
    document.documentElement.style.overflow = ''
    document.documentElement.style.touchAction = ''
    document.body.style.touchAction = ''

    scrollAcceleration = 1
    cachedCalendarRect = null

    window.removeEventListener('mousemove', onDragMove)
    window.removeEventListener('mouseup', onDragEnd)
    window.removeEventListener('touchmove', onDragMove)
    window.removeEventListener('touchend', onDragEnd)
    window.removeEventListener('blur', handleBlur)
}

const datepickerOpen = () => {
    modalStore.toggleSetting('isDatepickerOpen')
}

const isMenuOpenRight = computed(() => modalStore.isMenuOpenRight)
const isDatepickerOpen = computed(() => modalStore.isDatepickerOpen)
const isDatepickerToggle = computed(() => modalStore.isDatepickerToggle)

const deleteTask = async (taskId) => {
    const task = taskStore.setCurrentTask(taskId)
    const label = taskTypeTranslations[task?.title] || 'задачу'
    await confirmAction({
        message: 'Вы уверены, что хотите удалить ' + label + '?',
        action: async () => {
            if (task?.id) {
                await taskStore.removeTask(task.id)
                modalStore.closeModal()
            } else {
                errorModalStore.openErrorModal(
                    'Невозможно удалить',
                    label + '. ',
                    label + ' не найдена.'
                )
                return false
            }
        },
        successTitle: 'Успех',
        successMessage: label + ' удалена!'
    })
}

const editTask = (task) => {
    taskStore.setCurrentTask(task)
    if (task) {
        modalStore.openModal(translateTaskType(task.title) + ' | Редактирование', TaskForm, {
            mode: 'edit',
            task
        })
    } else {
        errorModalStore.openErrorModal(
            'Невозможно отредактировать ',
            taskTypeTranslations[task.title] + '. ',
            taskTypeTranslations[task.title] + ' не найдена.'
        )
    }
}

const openAddTaskModal = (date, hour) => {
    const formattedHour = `${hour.toString().padStart(2, '0')}:00:00`
    modalStore.openModal('Добавление в календарь', TaskForm, {
        mode: 'create',
        hour: formattedHour
    })
    taskStore.setSelectedDate(date)
}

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
    menuStore.hideMenu()
}

const localDates = ref([])

const props = defineProps({
    selectedDates: Array,
    filterCriteria: Array,
    activeMonth: {
        type: Date,
        default: null
    }
})

const emit = defineEmits(['month-change'])

const isScheduleView = computed({
    get: () => modalStore.calendarViewMode === 'schedule',
    set: (value) => {
        modalStore.setAndPersistSetting('calendarViewMode', value ? 'schedule' : 'calendar')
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

const openViewTaskModal = (task) => {
    if (task) {
        taskStore.setCurrentTask(task)
        modalStore.openModal(translateTaskType(task.title) + ' | Просмотр', ViewTask)
    } else {
        errorModalStore.openErrorModal('Задача не найдена.')
    }
}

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

const cloneDateOnly = (date) => new Date(date.getFullYear(), date.getMonth(), date.getDate())

const setScheduleMonth = (date) => {
    const anchor = date instanceof Date && !Number.isNaN(date.getTime()) ? date : new Date()
    const monthStart = new Date(anchor.getFullYear(), anchor.getMonth(), 1)
    scheduleMonthDate.value = monthStart
    scheduleStart.value = new Date(monthStart.getFullYear(), monthStart.getMonth(), 1, 0, 0, 0, 0)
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

const capitalizeFirst = (value) => (value ? value.charAt(0).toUpperCase() + value.slice(1) : value)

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

const isScheduleMonthCurrent = computed(() => {
    if (!scheduleMonthDate.value) return true
    const now = new Date()
    return (
        scheduleMonthDate.value.getFullYear() === now.getFullYear() &&
        scheduleMonthDate.value.getMonth() === now.getMonth()
    )
})

const resetScheduleMonth = () => {
    const currentMonth = new Date()
    setScheduleMonth(currentMonth)
    emitMonthChange(currentMonth)
}

const initScheduleRange = () => {
    const week = datesToShow.value.filter(Boolean)
    const activeMonth =
        props.activeMonth instanceof Date && !Number.isNaN(props.activeMonth.getTime())
            ? cloneDateOnly(props.activeMonth)
            : null
    const baseDate = activeMonth || (week[0] ? cloneDateOnly(week[0]) : cloneDateOnly(new Date()))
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
    const containerRect = container.getBoundingClientRect()
    const cellRect = cell.getBoundingClientRect()
    const targetTop = container.scrollTop + (cellRect.top - containerRect.top) - 8
    container.scrollTo({ top: Math.max(0, targetTop), behavior: 'smooth' })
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
    const containerRect = container.getBoundingClientRect()
    const wrapperRect = wrapper.getBoundingClientRect()
    const timeCol =
        parseFloat(getComputedStyle(container).getPropertyValue('--cal-time-col-width')) || 0
    const targetLeft = container.scrollLeft + (wrapperRect.left - containerRect.left) - timeCol - 6
    container.scrollTo({ left: Math.max(0, targetLeft), behavior: 'smooth' })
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

const getTasksForDateAndHour = (date, hour) => {
    return taskStore.tasks
        .filter((task) => {
            const isTaskFiltered =
                props.filterCriteria.length === 0 || props.filterCriteria.includes(task.direction)

            if (isTaskFiltered) {
                if (!task || !task.date) return false
                const taskDate = parseLocalDate(task.date)
                const taskHour = parseInt((task.time || '00:00').split(':')[0])

                return taskDate.toDateString() === date.toDateString() && taskHour === hour
            }

            return false
        })
        .sort((a, b) => (a.time || '').localeCompare(b.time || ''))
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

const getScheduleTaskIcon = (task) => {
    const direction = task?.direction || (isBirthday(task) ? 'happy' : 'note')
    if (direction === 'happy') return 'birthday'
    if (direction === 'task') return 'task'
    return 'note'
}

const getScheduleTaskType = (task) => {
    const direction = task?.direction || (isBirthday(task) ? 'happy' : 'note')
    return taskTypeTranslations[direction] || translateTaskType(direction)
}

const taskTypeTranslations = {
    task: 'Задача',
    note: 'Заметка',
    happy: 'День рождения'
}

const translateTaskType = (type) => {
    return taskTypeTranslations[type] || type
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
const isResetButtonVisible = ref(false)

const CURRENT_TIME_SAFE_ZONE = 120
const FLOATING_ACTIONS_HIDE_DELAY = 2500
const FLOATING_ACTIONS_ACTIVITY_EVENT = 'app-floating-actions:activity'

const getCalendarContainer = () => document.querySelector('.event-calendar')

const getCurrentTimeTarget = () => {
    const container = getCalendarContainer()
    if (!container) return null

    const timeCells = document.querySelectorAll('.time__cell')
    const currentHourElement = Array.from(timeCells).find((cell) =>
        cell.textContent.trim().startsWith(currentHour.value.toString().padStart(2, '0'))
    )

    const currentDayIndex = new Date().getDay() === 0 ? 7 : new Date().getDay()
    const currentDateElement = document.querySelector(`.day__header:nth-child(${currentDayIndex})`)

    if (!currentHourElement || !currentDateElement) return null

    return {
        container,
        targetTop:
            currentHourElement.offsetTop -
            container.clientHeight / 2 +
            currentHourElement.clientHeight / 2,
        targetLeft:
            currentDateElement.offsetLeft -
            container.clientWidth / 2.2 +
            currentDateElement.clientWidth / 2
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

const handleUserScroll = () => {
    updateScrollShadows()

    if (isProgrammaticScroll) return

    const away = updateAwayFromCurrentTime()

    if (away) {
        if (!isResetButtonVisible.value) {
            isResetButtonVisible.value = true
            setFloatingActionsPinned(true)
        }
    } else {
        if (isResetButtonVisible.value) {
            isResetButtonVisible.value = false
            setFloatingActionsPinned(false)
        }
    }
}

const handleScrollIntent = () => {
    if (isProgrammaticScroll) return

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

    isResetButtonVisible.value = false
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
        updateScrollShadows()
    }

    container.addEventListener('scrollend', finishProgrammaticScroll, { once: true })

    container.scrollTo({
        top: target.targetTop,
        left: target.targetLeft,
        behavior: 'smooth'
    })

    programmaticScrollTimer = setTimeout(finishProgrammaticScroll, 1200)
}

const setFloatingActionsPinned = (pinned) => {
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

const scrollShadows = ref({
    top: false,
    right: false,
    bottom: false,
    left: false
})

const SCROLL_EDGE_EPSILON = 2

const updateScrollShadows = () => {
    const calendar = getCalendarContainer()

    if (!calendar) return

    const maxScrollLeft = Math.max(0, calendar.scrollWidth - calendar.clientWidth)

    const maxScrollTop = Math.max(0, calendar.scrollHeight - calendar.clientHeight)

    const scrollLeft = calendar.scrollLeft
    const scrollTop = calendar.scrollTop

    scrollShadows.value = {
        top: maxScrollTop > SCROLL_EDGE_EPSILON && scrollTop > SCROLL_EDGE_EPSILON,

        right:
            maxScrollLeft > SCROLL_EDGE_EPSILON && scrollLeft < maxScrollLeft - SCROLL_EDGE_EPSILON,

        bottom:
            maxScrollTop > SCROLL_EDGE_EPSILON && scrollTop < maxScrollTop - SCROLL_EDGE_EPSILON,

        left: maxScrollLeft > SCROLL_EDGE_EPSILON && scrollLeft > SCROLL_EDGE_EPSILON
    }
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
    cancelDragTimer()
    if (scrollRaf) {
        cancelAnimationFrame(scrollRaf)
        scrollRaf = null
    }
    if (renderRaf) {
        cancelAnimationFrame(renderRaf)
        renderRaf = null
    }
})
</script>
<template>
    <div
        class="calendar-wrapper relative"
        :class="{
            'can-scroll-top': scrollShadows.top,
            'can-scroll-right': scrollShadows.right,
            'can-scroll-bottom': scrollShadows.bottom,
            'can-scroll-left': scrollShadows.left,
            'is-schedule-view': isScheduleView
        }"
    >
        <div class="day-header-scroll-shadow" aria-hidden="true" />
        <div class="cornered__calendar__task__pc__up">
            <AppIcon name="corner-pc-up" color="var(--white__gray)" viewBox="0 0 170 130" />
        </div>
        <div class="cornered__calendar__task__pc__down">
            <AppIcon name="corner-pc-down" color="var(--white__gray)" viewBox="0 0 182 42" />
        </div>
        <div class="cornered__calendar__task__pc__up__right" :class="[{ open: isMenuOpenRight }]">
            <AppIcon name="corner-pc-up-right" color="var(--white__gray)" viewBox="0 0 32 130" />
        </div>
        <div
            class="cornered__calendar__task__mobile__up"
            :class="[{ d__none__important: isDatepickerOpen }]"
        >
            <AppIcon name="corner-mobile-up" color="var(--white__gray)" viewBox="0 0 96 96" />
        </div>
        <div
            class="cornered__calendar__task__mobile__down"
            :class="[{ d__none__important: isDatepickerOpen }]"
        >
            <AppIcon name="corner-mobile-down" color="var(--white__gray)" viewBox="0 0 73 27" />
        </div>
        <div
            class="cornered__calendar__task__mobile__up__right"
            :class="[{ d__none__important: isDatepickerOpen }, { open: isMenuOpenRight }]"
        >
            <AppIcon name="corner-mobile-up-right" color="var(--white__gray)" viewBox="0 0 32 90" />
        </div>

        <div
            v-show="!isScheduleView"
            class="event-calendar relative scrollbar scrollbar--hidden"
            :class="[
                { full__screen: isFullscreen },
                { open__datepicker: !isDatepickerToggle && !isMenuOpenRight && !isFullscreen },
                { 'is-dragging': isDragging }
            ]"
        >
            <teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
                <transition name="scroll-btn-pop">
                    <AppButton
                        class="event__fixed__full__screen reset__btn__fixed floating-action-btn f faic fjcc pointer"
                        v-if="isResetButtonVisible && !isScheduleView"
                        @click="scrollToCurrentTime"
                        title="Вернуться к текущему времени"
                        aria-label="Вернуться к текущему времени"
                        hint-u="Вернуться к текущему времени"
                        :class="[
                            { d__none__important: isMenuOpenRight },
                            { d__none__important: isDatepickerOpen }
                        ]"
                    >
                        <AppIcon name="refresh" size="24" color="var(--white)" />
                    </AppButton>
                </transition>
            </teleport>
            <div class="time__bar__container">
                <div class="time__zone__header f faic fjcc">
                    <div class="time__zone f faic fjcc">UTC {{ timeZoneOffset }}</div>
                </div>
                <div class="settings__header f faic fjcc">
                    <transition name="scale-0">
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
                        <div v-for="date in datesToShow" :key="date" class="task__wraper">
                            <div
                                v-for="hour in hours"
                                :key="hour"
                                class="card"
                                :data-date-index="datesToShow.indexOf(date)"
                                :data-hour-index="hour"
                                @contextmenu="handleWrapperContextMenu($event, date, hour)"
                            >
                                <div
                                    class="card__container__scroll f fdc g6 scrollbar scrollbar--light"
                                >
                                    <TransitionGroup name="fade">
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
                                                    style="color: var(--interactive-color)"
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
                                                class="content__body relative scrollbar scrollbar--light"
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
                            style="color: var(--interactive-color)"
                        />
                        <AppIcon
                            v-if="draggedTask.direction === 'happy'"
                            name="birthday"
                            :size="25"
                        />
                        <AppIcon v-if="draggedTask.direction === 'note'" name="note" :size="25" />
                    </div>
                    <div class="content__body scrollbar scrollbar--light">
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

        <div v-if="isScheduleView" class="schedule-view scrollbar f fdc g12">
            <div class="schedule-header f faic fjcsb g12">
                <AppButton
                    class="schedule-nav-btn f faic fjcc pointer"
                    aria-label="Предыдущий месяц"
                    hint-u="Предыдущий месяц"
                    @click="shiftScheduleMonth(-1)"
                >
                    <AppIcon
                        name="arrow-down"
                        size="18"
                        color="var(--blue__white)"
                        class="rotate-90"
                    />
                </AppButton>
                <div class="schedule-heading f fdc faic g2 f-g-1">
                    <span class="schedule-range">{{ scheduleRangeLabel }}</span>
                    <span class="schedule-subtitle">Событий: {{ scheduleEventsCount }}</span>
                </div>
                <AppButton
                    v-if="!isScheduleMonthCurrent"
                    class="schedule-nav-btn schedule-nav-btn--reset f faic fjcc pointer"
                    aria-label="Вернуться к текущему месяцу"
                    hint-u="Вернуться к текущему месяцу"
                    @click="resetScheduleMonth"
                >
                    <AppIcon name="refresh" size="18" color="var(--blue__white)" />
                </AppButton>
                <AppButton
                    class="schedule-nav-btn f faic fjcc pointer"
                    aria-label="Следующий месяц"
                    hint-u="Следующий месяц"
                    @click="shiftScheduleMonth(1)"
                >
                    <AppIcon
                        name="arrow-down"
                        size="18"
                        color="var(--blue__white)"
                        class="rotate-minus-90"
                    />
                </AppButton>
            </div>

            <div v-if="scheduleDays.length === 0" class="schedule-empty f fdc faic fjcc g6">
                <AppIcon name="calendar" size="32" color="var(--blue__white-mutted-4)" />
                <span>В этом месяце событий нет</span>
            </div>

            <div v-else class="schedule-days-list f fdc g12">
                <section v-for="day in scheduleDays" :key="day.key" class="schedule-day f fdc g6">
                    <div
                        class="schedule-day__title f faic fjcsb g8"
                        :class="{ 'current-day': day.isToday }"
                    >
                        <span class="schedule-day__name f faic g6 fw-w">
                            <span class="schedule-day__weekday">{{ day.weekday }}</span>
                            <span class="schedule-day__date">{{ day.dayLabel }}</span>
                            <span v-if="day.isToday" class="schedule-today-tag">Сегодня</span>
                        </span>
                        <span class="schedule-day__count">{{ day.tasks.length }}</span>
                    </div>
                    <div class="f fdc g6">
                        <article
                            v-for="task in day.tasks"
                            :key="task.id ?? `${task.date}-${task.time}-${task.description}`"
                            class="schedule-task f fdc g6 pointer"
                            @click="openViewTaskModal(task)"
                        >
                            <div class="schedule-task__head f faic fjcsb g8">
                                <span class="schedule-task__time">{{
                                    (task.time || '00:00').slice(0, 5)
                                }}</span>
                                <span class="schedule-task__type f faic g4">
                                    <AppIcon :name="getScheduleTaskIcon(task)" size="14" />
                                    {{ getScheduleTaskType(task) }}
                                </span>
                            </div>
                            <div class="schedule-task__body f fdc">
                                <span class="schedule-task__title">{{
                                    task.description || getScheduleTaskType(task)
                                }}</span>
                                <template v-if="isBirthday(task)">
                                    <span class="schedule-task__line"
                                        >Группа: {{ task.group_name || 'Группа не указана' }}</span
                                    >
                                    <span class="schedule-task__line"
                                        >Дата: {{ formattedDate(task.date) || 'Дата' }}</span
                                    >
                                    <span class="schedule-task__line"
                                        >Исполняется:
                                        {{ task.age ? task.age + ' лет' : 'Нет данных' }}</span
                                    >
                                </template>
                            </div>
                        </article>
                    </div>
                </section>
            </div>
        </div>

        <teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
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
<style scoped>
* {
    scroll-behavior: smooth;
}

.event-calendar.is-dragging,
.event-calendar.is-dragging * {
    scroll-behavior: auto !important;
}

.dragging-original {
    opacity: 0.4 !important;
    pointer-events: none;
}

.content__body {
    overflow-y: auto;
    padding: 0 var(--padding-24);
    background-image: repeating-linear-gradient(
        var(--transparent) 0px,
        var(--transparent) 29px,
        var(--main-color-mutted-2) 29px,
        var(--main-color-mutted-2) 30px
    );
    background-size: 100% 30px;
    background-attachment: local;
    background-position: 0 0;
    line-height: 30px;
}

.content__body p {
    margin: 0;
    word-break: break-word;
    white-space: pre-wrap;
    color: var(--blue__white);
}

.content__body.no-scroll {
    overflow: hidden !important;
}

.drag-preview {
    transition: none !important;
    border-radius: var(--border-radius-30);
    overflow: hidden;
    will-change: transform;
    box-shadow: 0 20px 60px var(--black-solid-mutted-4);
}

.drag-preview.task {
    box-shadow:
        0 0 40px var(--accent-blue-glow),
        0 20px 60px var(--black-solid-mutted-3);
}

.drag-preview.happy {
    box-shadow:
        0 0 40px var(--calendar-danger-glow),
        0 20px 60px var(--black-solid-mutted-3);
}

.drag-preview.note {
    box-shadow:
        0 0 40px var(--accent-orange-glow),
        0 20px 60px var(--black-solid-mutted-3);
}

.drag-preview .content__header {
    padding: var(--padding-12) var(--padding-12);
}

.drag-preview .content__body {
    background-color: var(--surface-raised) !important;
    overflow: hidden !important;
}

.fixed {
    position: fixed !important;
}

.schedule-view {
    flex: 1;
    min-width: 0;
    min-height: 0;
    overflow-y: auto;
    background-color: var(--surface-primary);
    border-radius: var(--border-radius-30);
    padding: 12px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    overscroll-behavior: contain;
}

.calendar-wrapper.is-schedule-view::before,
.calendar-wrapper.is-schedule-view::after,
.calendar-wrapper.is-schedule-view .day-header-scroll-shadow,
.calendar-wrapper.is-schedule-view .cornered__calendar__task__pc__up,
.calendar-wrapper.is-schedule-view .cornered__calendar__task__pc__down,
.calendar-wrapper.is-schedule-view .cornered__calendar__task__pc__up__right,
.calendar-wrapper.is-schedule-view .cornered__calendar__task__mobile__up,
.calendar-wrapper.is-schedule-view .cornered__calendar__task__mobile__down,
.calendar-wrapper.is-schedule-view .cornered__calendar__task__mobile__up__right {
    display: none !important;
    box-shadow: none !important;
}

.schedule-header {
    position: sticky;
    top: -12px;
    z-index: 5;
    margin: -12px -12px 0;
    padding: 10px 12px;
    background-color: var(--surface-primary);
    box-shadow: inset 0 -1px 0 var(--blue__white-mutted-1);
}

.schedule-heading {
    min-width: 0;
}

.schedule-range {
    color: var(--blue__white);
    font-size: 15px;
    font-weight: 700;
    line-height: 1.2;
    text-align: center;
    text-transform: none;
}

.schedule-subtitle {
    color: var(--blue__white-mutted-6);
    font-size: 10.5px;
    font-weight: 600;
    line-height: 1.2;
}

.schedule-nav-btn {
    width: 36px;
    height: 36px;
    padding: 0 !important;
    border-radius: var(--border-radius-50);
    background-color: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-3);
    color: var(--blue__white);
    flex: 0 0 36px;
}

.schedule-nav-btn:hover {
    background-color: var(--main-color-mutted-1);
    box-shadow: inset 0 0 0 2px var(--blue__white);
}

.schedule-empty {
    color: var(--blue__white-mutted-6);
    font-size: 12px;
    font-weight: 600;
    text-align: center;
    padding: 32px 12px;
    gap: 8px;
}

.schedule-days-list {
    gap: 10px;
}

.schedule-day__title {
    color: var(--blue__white);
    font-size: 12px;
    font-weight: 700;
    padding: 2px 2px 0;
}

.schedule-day__name {
    min-width: 0;
    gap: 6px;
}

.schedule-day__weekday {
    color: var(--blue__white);
}

.schedule-day__date {
    color: var(--blue__white-mutted-6);
    font-weight: 600;
}

.schedule-day__title.current-day .schedule-day__weekday,
.schedule-day__title.current-day .schedule-day__date {
    color: var(--red);
}

.schedule-today-tag {
    padding: 1px 7px;
    border-radius: 999px;
    background-color: var(--red);
    color: var(--white);
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}

.schedule-day__count {
    min-width: 20px;
    height: 20px;
    padding: 0 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 999px;
    background-color: var(--main-color-mutted-1);
    color: var(--blue__white);
    font-size: 10px;
    font-weight: 700;
}

.schedule-task {
    --schedule-accent: var(--main-color);
    position: relative;
    padding: 8px 10px 10px 12px;
    border-radius: var(--border-radius-20);
    background-color: var(--surface-primary);
    box-shadow:
        inset 0 0 0 1px var(--blue__white-mutted-2),
        inset 3px 0 0 0 var(--schedule-accent);
    cursor: pointer;
    transition:
        background-color var(--app-transition-speed),
        box-shadow var(--app-transition-speed);
}

.schedule-task:hover {
    background-color: var(--main-color-mutted-1);
    box-shadow:
        inset 0 0 0 1px var(--blue__white-mutted-4),
        inset 3px 0 0 0 var(--schedule-accent);
}

.schedule-task__type svg path {
    stroke: var(--schedule-accent) !important;
}

.schedule-task__head {
    gap: 8px;
}

.schedule-task__time {
    padding: 2px 8px;
    border-radius: 999px;
    background-color: var(--main-color-mutted-1);
    color: var(--blue__white);
    font-size: 11px;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
}

.schedule-task__type {
    gap: 4px;
    color: var(--blue__white-mutted-7);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    white-space: nowrap;
}

.schedule-task__type svg {
    color: var(--schedule-accent);
    flex: 0 0 auto;
}

.schedule-task__body {
    padding-top: 4px;
    background-image: repeating-linear-gradient(
        var(--transparent) 0px,
        var(--transparent) 23px,
        var(--blue__white-mutted-1) 23px,
        var(--blue__white-mutted-1) 24px
    );
    background-position: 0 4px;
}

.schedule-task__title {
    color: var(--blue__white);
    font-size: 13px;
    font-weight: 600;
    line-height: 24px;
    overflow-wrap: anywhere;
}

.schedule-task__line {
    color: var(--blue__white-mutted-7);
    font-size: 11px;
    line-height: 24px;
    overflow-wrap: anywhere;
}

.calendar-wrapper {
    flex: 1;
    min-width: 0;
    min-height: 0;
    height: 100%;
    display: flex;
    flex-direction: column;
    /* ─── Единые параметры сетки календаря ───
       Меняй здесь — применится везде */
    --cal-cell-height: 307px;
    --cal-header-height: 82px;
    --cal-time-col-width: 134px;
}

.calendar-wrapper {
    --calendar-shadow-top: inset 0 8px 10px -10px var(--transparent);
    --calendar-shadow-right: inset -8px 0 10px -10px var(--transparent);
    --calendar-shadow-bottom: inset 0 -8px 10px -10px var(--transparent);
    --calendar-shadow-left: inset 8px 0 10px -10px var(--transparent);
}

.calendar-wrapper.can-scroll-top {
    --calendar-shadow-top: inset 0 8px 10px -10px var(--black-mutted-4);
}

.calendar-wrapper.can-scroll-right {
    --calendar-shadow-right: inset -8px 0 10px -10px var(--black-mutted-4);
}

.calendar-wrapper.can-scroll-bottom {
    --calendar-shadow-bottom: inset 0 -8px 10px -10px var(--black-mutted-4);
}

.calendar-wrapper.can-scroll-left {
    --calendar-shadow-left: inset 8px 0 10px -10px var(--black-mutted-4);
}

.calendar-wrapper::after {
    content: '';
    position: absolute;

    top: var(--cal-header-height);
    right: 0;
    bottom: 0;
    left: var(--cal-time-col-width);
    margin-top: var(--gap-6);
    margin-left: var(--gap-6);
    border-radius: var(--border-radius-30);
    pointer-events: none;
    z-index: 100;
    box-shadow:
        var(--calendar-shadow-top), var(--calendar-shadow-right), var(--calendar-shadow-bottom),
        var(--calendar-shadow-left);
    transition: box-shadow var(--app-transition-speed);
}

.calendar-wrapper::before {
    content: '';
    position: absolute;
    left: 0;
    top: var(--cal-header-height);
    margin-top: var(--gap-6);
    width: var(--cal-time-col-width);
    bottom: 0;
    pointer-events: none;
    box-shadow: var(--calendar-shadow-top), var(--calendar-shadow-bottom);
    transition: box-shadow var(--app-transition-speed);
    z-index: 100;
    border-radius: var(--border-radius-30);
}

.day-header-scroll-shadow {
    position: absolute;
    top: 0;
    left: var(--cal-time-col-width);
    margin-left: var(--gap-6);
    right: 0;
    height: var(--cal-header-height);
    pointer-events: none;
    z-index: 100;
    border-radius: var(--border-radius-30);
    box-shadow: var(--calendar-shadow-left), var(--calendar-shadow-right);
    transition: box-shadow var(--app-transition-speed);
}

.cornered__calendar__task__mobile__up,
.cornered__calendar__task__mobile__up__right,
.cornered__calendar__task__mobile__down,
.cornered__calendar__task__pc__down,
.cornered__calendar__task__pc__up__right,
.cornered__calendar__task__pc__up {
    pointer-events: none;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    position: absolute;
    z-index: 99;
    color: var(--white__gray);
    transition: color var(--app-transition-speed) var(--motion-ease-standard);
}

.cornered__calendar__task__mobile__up svg,
.cornered__calendar__task__mobile__up path,
.cornered__calendar__task__mobile__up__right svg,
.cornered__calendar__task__mobile__up__right path,
.cornered__calendar__task__mobile__down svg,
.cornered__calendar__task__mobile__down path,
.cornered__calendar__task__pc__down svg,
.cornered__calendar__task__pc__down path,
.cornered__calendar__task__pc__up__right svg,
.cornered__calendar__task__pc__up__right path,
.cornered__calendar__task__pc__up svg,
.cornered__calendar__task__pc__up path {
    fill: currentColor;
    color: inherit;
    transition:
        fill var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard);
}

.cornered__calendar__task__pc__up {
    top: -2px;
    left: 0px;
}

.cornered__calendar__task__pc__up svg {
    width: 170px;
    height: 130px;
}

.cornered__calendar__task__pc__down {
    bottom: -2px;
    left: -2px;
}

.cornered__calendar__task__pc__down svg {
    width: 182px;
    height: 42px;
}

.cornered__calendar__task__pc__up__right {
    top: -2px;
    right: -2px;
}

.cornered__calendar__task__pc__up__right svg {
    width: 32px;
    height: 130px;
}

.cornered__calendar__task__mobile__up,
.cornered__calendar__task__mobile__up__right,
.cornered__calendar__task__mobile__down {
    display: none;
}

.cornered__calendar__task__mobile__up svg {
    width: 96px;
    height: 96px;
}

.cornered__calendar__task__mobile__down svg {
    width: 73px;
    height: 27px;
}

.cornered__calendar__task__mobile__up__right svg {
    width: 32px;
    height: 90px;
}

.event-calendar.full__screen {
    border-radius: 0 !important;
    margin: 0;
}

.event-calendar {
    width: 100%;
    height: 100%;
    flex: 1;
    min-height: 0;
    min-width: 0;
    overflow: auto;
    display: grid;
    gap: var(--gap-6);
    grid-template-columns: var(--cal-time-col-width) 1fr;
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.event-calendar__content {
    display: flex;
    flex-direction: column;
    gap: var(--gap-6);
}

.event-calendar .card,
.event-calendar__content .card {
    box-shadow: inset 0 0 0 1px var(--white-mutted-3);
}

.time__bar {
    display: flex;
    flex-direction: column;
    gap: var(--gap-6);
}

.time__bar__container {
    display: flex;
    flex-direction: column;
    gap: var(--gap-6);
    position: sticky;
    top: 0;
    left: 0;
    z-index: 10;
    background-color: var(--surface-primary);
}

.time__bar__container::after {
    content: '';
    position: absolute;
    top: 0;
    bottom: 0;
    left: 100%;
    width: var(--gap-6);
    background-color: var(--surface-primary);
    pointer-events: none;
}

.time__cell {
    display: flex;
    align-items: flex-start;
    justify-content: center;
    position: relative;
    height: var(--cal-cell-height);
    font-size: 20px;
    background-color: var(--interactive-color);
    border-radius: var(--border-radius-30);
    box-shadow: inset 0 0 0 1px var(--white-mutted-3);
    cursor: pointer;
    transition:
        background-color var(--app-transition-speed),
        box-shadow var(--app-transition-speed);
}

.time__cell:hover {
    background-color: var(--main-color-mutted-95);
    box-shadow: inset 0 0 0 1px var(--white-mutted-4);
}

.time__cell span {
    margin: 20px 0;
    position: sticky;
    top: 130px;
}

.current-hour {
    background-color: var(--red);
}

.current-hour span {
    color: var(--white) !important;
}

.current-day {
    background-color: var(--red) !important;
}

.day__header__container {
    position: sticky;
    top: 0;
    left: 0;
    z-index: 9;
    display: flex;
    gap: var(--gap-6);
    background-color: var(--surface-primary);
}

.day__header__container::after {
    content: '';
    position: absolute;
    left: 0;
    right: 0;
    top: 100%;
    height: var(--gap-6);
    background-color: var(--surface-primary);
    pointer-events: none;
    box-shadow: 0 14px 16px -14px var(--transparent);
    transition: box-shadow var(--app-transition-speed);
}

.task__container {
    height: 100%;
}

.task {
    gap: var(--gap-6);
    display: flex;
    width: 100%;
    height: 100%;
}

.card {
    padding: var(--padding-6);
    border-radius: var(--border-radius-30);
    transition: background-color var(--app-transition-speed);
    background-color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--white-mutted-3);
}

.card__container__scroll {
    overflow: hidden;
    height: 100%;
    border-radius: var(--border-radius-30);
}

.card:hover {
    background-color: var(--main-color-mutted-95);
}

.task__wraper {
    transition: background-color var(--app-transition-speed);
    flex: 1 0 292px;
    min-width: 292px;
    height: 100%;
    display: grid;
    gap: var(--gap-6);
    grid-template-rows: repeat(24, var(--cal-cell-height));
}

.content {
    word-break: break-word;
    transition:
        background-color var(--app-transition-speed),
        opacity var(--motion-duration-moderate) var(--motion-ease-standard);
    cursor: pointer;
    position: relative;
    z-index: 8;
    background-color: var(--surface-primary);
    border-radius: var(--border-radius-30);
    width: 100%;
    height: 100%;
    min-height: 72px;
    overflow: hidden;
}

.content.fade-enter-active,
.content.fade-leave-active {
    transition:
        opacity var(--motion-duration-moderate) var(--motion-ease-standard),
        background-color var(--app-transition-speed);
}

.content.fade-enter-from,
.content.fade-leave-to {
    opacity: 0;
}

.content.fade-leave-active {
    pointer-events: none;
}

.content.fade-move {
    transition: transform var(--motion-duration-moderate) var(--motion-ease-standard);
}

.content__header {
    color: var(--white);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: var(--padding-12);
    font-size: 18px;

    height: 36px;
}

.content__body {
    font-size: 18px;
    color: var(--blue__white);
    padding: 0 var(--padding-24);
    line-height: 30px;
    height: auto;
    flex: 1 1 auto;
    min-height: 0;
    border-radius: var(--border-bottom-radius-30);
}

.time__zone__header {
    width: var(--cal-time-col-width);
    height: var(--cal-header-height);
    background-color: var(--surface-primary);
    box-shadow: 0 6px 0 0 var(--white__gray);
    font-size: 20px;
    text-transform: uppercase;
    flex-shrink: 0;
    position: sticky;
    top: 0;
    left: 0;
    z-index: 10;
}

.time__zone__header .time__zone {
    transition: all var(--app-transition-speed);
    width: 100%;
    height: 100%;
    background-color: var(--interactive-color);
    border-radius: var(--border-radius-30);
}

.day__header {
    flex: 1 0 292px;
    min-width: 292px;
    background-color: var(--interactive-color);
    height: var(--cal-header-height);
    border-radius: var(--border-radius-30);
}

.day-name {
    font-size: 20px;
}

.day-number {
    font-size: 40px;
}

.settings__header {
    display: none;
}

@media (max-width: 1440px) {
    .cornered__calendar__task__mobile__up,
    .cornered__calendar__task__mobile__up__right,
    .cornered__calendar__task__mobile__down {
        display: none;
    }
}

@media (max-width: 1040px) {
    .calendar-wrapper::before,
    .calendar-wrapper::after,
    .day-header-scroll-shadow,
    .cornered__calendar__task__mobile__up,
    .cornered__calendar__task__mobile__up__right,
    .cornered__calendar__task__mobile__down,
    .cornered__calendar__task__pc__up,
    .cornered__calendar__task__pc__down,
    .cornered__calendar__task__pc__up__right {
        display: none !important;
        box-shadow: none !important;
    }

    .time__bar__container::after,
    .day__header__container::after {
        display: none !important;
    }

    .time__bar__container {
        z-index: 30;
        box-shadow:
            6px 0 0 0 var(--white__gray),
            -6px 0 0 0 var(--white__gray),
            0 -6px 0 0 var(--white__gray);
    }

    .time__cell,
    .settings__header {
        box-shadow: none !important;
    }

    .card__container__scroll .content {
        border-radius: var(--border-radius-24) !important;
    }

    .cornered__calendar__task__pc__down,
    .cornered__calendar__task__pc__up__right,
    .cornered__calendar__task__pc__up {
        display: none;
    }

    .task__container .card,
    .task__container .card__container__scroll {
        border-radius: var(--border-radius-24);
    }

    .time__zone__header {
        display: none;
    }

    .open .event-calendar {
        width: 100%;
        min-width: 0;
    }

    .event-calendar {
        color: var(--interactive-color);
        background-color: var(--surface-primary);
        width: auto;
        min-width: 0;
        flex: 1;
        border-radius: var(--border-radius-24) !important;
        height: auto;
        align-self: stretch;
        min-height: 0;
        gap: var(--gap-6);
        margin: 6px;
        --cal-time-col-width: 44px;
        grid-template-columns: var(--cal-time-col-width) 1fr;
    }

    .time__bar {
        background-color: var(--surface-primary);
    }

    .time__cell {
        align-items: flex-start;
        justify-content: center;
        position: relative;
        background-color: var(--surface-primary);
        border-radius: 12px;
        box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2) !important;
        cursor: pointer;
        transition:
            background-color var(--app-transition-speed),
            box-shadow var(--app-transition-speed);
    }

    .time__cell:hover {
        background-color: var(--main-color-mutted-1);
        box-shadow: inset 0 0 0 2px var(--blue__white-mutted-4) !important;
    }

    .time__cell span {
        color: var(--blue__white);
        margin: 8px 0 0;
        padding: 0 2px;
        position: sticky;
        top: 64px;
        font-size: 11px;
        font-weight: 700;
        line-height: 1;
        letter-spacing: -0.2px;
        white-space: nowrap;
        writing-mode: horizontal-tb;
        text-orientation: mixed;
    }

    .time__cell.current-hour {
        background-color: var(--red);
        box-shadow: inset 0 0 0 1px var(--red) !important;
    }

    .current-hour {
        background-color: var(--red);
    }

    .card {
        background-color: var(--surface-primary);
        box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
        border-radius: 20px;
        padding: 4px;
    }

    .card:hover {
        background-color: var(--main-color-mutted-1);
    }

    .current-day {
        background-color: var(--red) !important;
    }

    .day__header__container {
        background-color: var(--surface-primary);
        gap: var(--gap-6);
        padding: 0;
        overflow: visible;
        position: sticky;
        top: 0;
        left: auto;
        z-index: 20;
        box-shadow:
            0 6px 0 0 var(--white__gray),
            0 -6px 0 0 var(--white__gray);
    }

    .task {
        border-radius: var(--border-radius-30);
        grid-template-columns: repeat(auto-fit, minmax(40vw, 1fr));
    }

    .task::after {
        background-image:
            linear-gradient(to right, var(--white) 1px, var(--transparent) 1px),
            linear-gradient(to bottom, var(--white) 1px, var(--transparent) 1px);
        background-size: 80vw 307px;
    }

    .content__header {
        display: flex;
        align-items: center;
        justify-content: center;
        padding: var(--padding-12);
        font-size: 18px;
        height: 36px;
    }

    .settings__header {
        display: flex;
        background-color: var(--surface-primary);
        width: 44px;
        height: 44px;
        font-size: 20px;
        text-transform: uppercase;
        flex-shrink: 0;
        position: sticky;
        top: 0;
        left: 0;
        z-index: 10;
    }

    .settings__btn {
        background-color: var(--surface-primary);
        border-radius: var(--border-radius-100);
        height: 100%;
        width: 100%;
        color: var(--interactive-color);
    }

    .time__cell.current-hour span {
        color: var(--white) !important;
    }

    .day__header,
    .day__header.current-day {
        background-color: var(--surface-primary) !important;
    }

    .day__header.current-day span {
        color: var(--red);
    }

    .day__header span {
        color: var(--interactive-color);
    }

    .day__header,
    .day__header.current-day {
        flex: 0 0 292px;
        width: 292px;
        min-width: 292px;
        height: 44px;
        border-radius: var(--border-radius-30);
        box-shadow: 0 0 0 2px var(--main-color) inset;
        flex-direction: row;
        gap: var(--gap-6);
        align-items: center;
        justify-content: center;
        line-height: 1;
        transition:
            background-color var(--app-transition-speed),
            box-shadow var(--app-transition-speed);
    }

    .day__header.current-day {
        box-shadow: 0 0 0 2px var(--red) inset;
    }

    .day-name {
        font-size: 14px;
    }

    .day-number {
        font-size: 20px;
    }

    .schedule-view {
        padding: 10px;
        gap: 8px;
        border-radius: 20px;
    }

    .schedule-header {
        top: -10px;
        margin: -10px -10px 0;
        padding: 8px 10px;
    }

    .schedule-task {
        padding: 8px 10px 8px 12px;
        border-radius: 16px;
    }

    .schedule-day__title {
        font-size: 11.5px;
    }

    .schedule-range {
        font-size: 14px;
    }

    .schedule-subtitle {
        font-size: 10px;
    }

    .schedule-nav-btn {
        width: 32px;
        height: 32px;
        flex: 0 0 32px;
    }

    .schedule-task__time {
        font-size: 10.5px;
    }

    .schedule-task__type {
        font-size: 9.5px;
    }

    .schedule-task__title {
        font-size: 12px;
    }

    .schedule-task__line {
        font-size: 10.5px;
    }
}

@media (max-width: 768px) {
    .full__screen .cornered__calendar__task__mobile__down {
        bottom: -2px;
    }

    .full__screen .cornered__calendar__task__mobile__up__right {
        top: 0;
        right: -2px;
    }

    .event-calendar {
        width: auto;
        flex: 1;
        min-height: 0;
        min-width: 0;
        overflow: auto;
        border-radius: var(--border-up-right-bottom-radius-30);
        height: auto;
        align-self: stretch;
        gap: var(--gap-6);
        margin: 6px;
    }

    .task {
        border-radius: var(--border-radius-30);
        grid-template-columns: repeat(auto-fit, minmax(60vw, 1fr));
    }

    .day__header {
        height: 44px;
        width: 292px;
        min-width: 292px;
    }
}
</style>
