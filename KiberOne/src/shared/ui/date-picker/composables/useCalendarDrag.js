import { ref, nextTick } from 'vue'
import { getUiScale } from '@/shared/lib/uiScale.js'
import { parseBigCalendarDate } from '../bigCalendarUtils.js'

export function useCalendarDrag({
    props,
    emit,
    taskStore,
    getDatesToShow,
    getTasksForDateAndHour
}) {
    const isDragging = ref(false)
    const draggedTask = ref(null)
    const dragPosition = ref({ x: 0, y: 0 })
    const dragOffset = ref({ x: 0, y: 0 })
    const longPressTimer = ref(null)
    const lastOriginalTask = ref(null)
    const dragDimensions = ref({ width: 0, height: 0 })
    let lastSwapTime = 0

    const parseLocalDate = parseBigCalendarDate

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

        const zoom = getUiScale()
        const rect = target.getBoundingClientRect()
        const width = rect.width / zoom
        const height = rect.height / zoom
        dragDimensions.value = {
            width,
            height
        }

        dragOffset.value = {
            x: width / 2,
            y: height / 2
        }

        dragPosition.value = {
            x: startX / zoom - dragOffset.value.x,
            y: startY / zoom - dragOffset.value.y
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
                    const currentThresholdX =
                        getEdgeThreshold(currentRect.width) * (isTouch ? 1 : 0.8)
                    const currentThresholdY =
                        getEdgeThreshold(currentRect.height) * (isTouch ? 1 : 0.8)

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

                if (
                    currentHourStr === targetHourStr &&
                    targetTask.date === draggedTask.value.date
                ) {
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
        const zoom = getUiScale()

        // Базовые координаты (целевые)
        const tx = clientX / zoom - dragOffset.value.x
        const ty = clientY / zoom - dragOffset.value.y

        // --- COLLISION & CLAMPING ---
        const margin = 15
        const screenW = window.innerWidth / zoom
        const screenH = window.innerHeight / zoom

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

                const newDate = getDatesToShow()[dateIndex]
                const newHour = hourIndex

                const formattedDate = ensureBackend_dateFormat(newDate)

                const originalDate = ensureBackend_dateFormat(lastOriginalTask.value.date)
                const originalHour = parseInt(
                    (lastOriginalTask.value.time || '00:00').split(':')[0]
                )
                const isDifferentSlot = originalDate !== formattedDate || originalHour !== newHour

                if (isDifferentSlot) {
                    // Только если сменили слот (день/час), ставим временное время,
                    // чтобы задача попала в новый список при расчете
                    draggedTask.value.date = formattedDate
                    draggedTask.value.time = `${newHour.toString().padStart(2, '0')}:59:59`
                }

                const tasksInSlot = getTasksForDateAndHour(newDate, newHour)
                let hasChanges = false
                let saveFailed = false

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

                    try {
                        const result = await taskStore.updateTask(
                            {
                                direction: slotTask.direction,
                                title: slotTask.title,
                                description: slotTask.description,
                                time: newTime,
                                date: formattedDate,
                                admin_id: props.actorId
                            },
                            slotTask.id
                        )
                        if (!result?.success && result?.status !== 'success') {
                            saveFailed = true
                            break
                        }
                        hasChanges = true
                    } catch {
                        saveFailed = true
                        break
                    }

                    slotTask.time = newTime
                    slotTask.date = formattedDate
                    await new Promise((resolve) => setTimeout(resolve, 50))
                }

                if (saveFailed) {
                    await taskStore.loadTasks(true)
                    emit('notify', { message: 'Не удалось сохранить все изменения календаря' })
                } else if (hasChanges) {
                    const originalDate = ensureBackend_dateFormat(lastOriginalTask.value.date)
                    const isDateChanged = originalDate !== formattedDate
                    const snapshot = lastOriginalTask.value.fullSnapshot

                    emit('notify', {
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
                            if (!snapshot) return false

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
                                        const result = await taskStore.updateTask(
                                            {
                                                direction: oldTask.direction,
                                                title: oldTask.title,
                                                description: oldTask.description,
                                                time: oldTask.time,
                                                date: oldTDate,
                                                admin_id: props.actorId
                                            },
                                            oldTask.id
                                        )
                                        if (!result?.success && result?.status !== 'success') {
                                            await taskStore.loadTasks(true)
                                            return false
                                        }
                                    }
                                }
                            }
                            await taskStore.loadTasks(true)
                            return true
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

    function disposeDrag() {
        cancelDragTimer()
        if (scrollRaf) {
            cancelAnimationFrame(scrollRaf)
            scrollRaf = null
        }
        if (renderRaf) {
            cancelAnimationFrame(renderRaf)
            renderRaf = null
        }
    }

    return {
        isDragging,
        draggedTask,
        lastOriginalTask,
        dragDimensions,
        parseLocalDate,
        startDragTimer,
        dragPreviewRef,
        disposeDrag
    }
}
