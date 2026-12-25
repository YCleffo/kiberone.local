import { ref, onMounted, watch } from 'vue'
import { useTaskStore } from '@/features/staff/public/tasks.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'
import { areSystemSoundsEnabled, getAppAudioContext } from '@/shared/lib/systemAudio.js'

const permissionStatus = ref('default')
let checkTimeout = null
const chimeTimeouts = new Set()
const notifiedTasks = ref(new Set())

const normalizeDateToISO = (str) => {
    if (!str) return ''
    let clean = str.replace(/\s*г\.?$/, '').trim()
    if (clean.includes('.')) {
        const parts = clean.split('.')
        if (parts.length === 3) {
            return `${parts[2]}-${parts[1].padStart(2, '0')}-${parts[0].padStart(2, '0')}`
        }
    }
    if (clean.includes('-')) {
        const parts = clean.split('-')
        if (parts.length === 3) {
            if (parts[0].length === 4) {
                return `${parts[0]}-${parts[1].padStart(2, '0')}-${parts[2].padStart(2, '0')}`
            } else {
                return `${parts[2]}-${parts[1].padStart(2, '0')}-${parts[0].padStart(2, '0')}`
            }
        }
    }
    return clean
}

export function useCalendarNotifications() {
    const taskStore = useTaskStore()
    const toastStore = useToastStore()
    const preferences = useUiPreferencesStore()

    // Проверка поддержки Native Notification API
    const isSupported = typeof window !== 'undefined' && 'Notification' in window

    const updatePermissionStatus = () => {
        if (!isSupported) {
            permissionStatus.value = 'unsupported'
            return
        }
        permissionStatus.value = Notification.permission
    }

    const requestPermission = async () => {
        if (!isSupported) return 'unsupported'

        try {
            const permission = await Notification.requestPermission()
            permissionStatus.value = permission
            return permission
        } catch {
            return Notification.permission
        }
    }

    // Воспроизведение приятного двухтонального звука уведомления без внешних аудио-файлов (Web Audio API)
    const playChime = () => {
        if (!areSystemSoundsEnabled()) return

        try {
            const ctx = getAppAudioContext()
            if (!ctx) return
            if (ctx.state !== 'running') return

            // Тон 1: Мягкий и глубокий (D5)
            const osc1 = ctx.createOscillator()
            const gain1 = ctx.createGain()
            osc1.type = 'sine'
            osc1.frequency.setValueAtTime(587.33, ctx.currentTime)
            gain1.gain.setValueAtTime(0.08, ctx.currentTime)
            gain1.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.3)
            osc1.connect(gain1)
            gain1.connect(ctx.destination)
            osc1.start()
            osc1.stop(ctx.currentTime + 0.3)

            // Тон 2: Гармоничный отклик (A5) с небольшой задержкой
            const chimeTimeout = setTimeout(() => {
                chimeTimeouts.delete(chimeTimeout)
                const osc2 = ctx.createOscillator()
                const gain2 = ctx.createGain()
                osc2.type = 'sine'
                osc2.frequency.setValueAtTime(880, ctx.currentTime)
                gain2.gain.setValueAtTime(0.08, ctx.currentTime)
                gain2.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.4)
                osc2.connect(gain2)
                gain2.connect(ctx.destination)
                osc2.start()
                osc2.stop(ctx.currentTime + 0.4)
            }, 120)
            chimeTimeouts.add(chimeTimeout)
        } catch {
            // empty
        }
    }

    const showNotification = (title, body, taskId) => {
        // 1. Проигрываем приятный звук chime
        playChime()

        // 2. Отправляем системное push-уведомление (если разрешено)
        if (isSupported && permissionStatus.value === 'granted') {
            try {
                const notification = new Notification(preferences.showNotificationPreviews ? title : 'Событие календаря', {
                    body: preferences.showNotificationPreviews ? body : 'Содержание скрыто',
                    icon: '/favicon.svg',
                    badge: '/favicon.svg',
                    tag: taskId,
                    requireInteraction: true
                })

                notification.onclick = () => {
                    window.focus()
                    notification.close()
                }
            } catch {
                // empty
            }
        }

        // 3. Дублируем в красивый in-app Toast на экране (всегда сработает во всех браузерах)
        toastStore.addToast({
            groupKey: 'calendar-alert',
            message: `${title} - ${body}`,
            hiddenMessage: 'Событие календаря',
            formatMessage: (count) => {
                const extra = Math.max(0, count - 1)
                const suffix = extra > 0 ? ` (+${extra})` : ''
                return `${title} - ${body}${suffix}`
            }
        })
    }

    // Очистка старой истории уведомлений, чтобы localStorage не переполнялся
    const cleanOldNotifiedTasks = (todayStr) => {
        let changed = false
        notifiedTasks.value.forEach((key) => {
            const parts = key.split('|')
            if (parts.length > 1) {
                const date = parts[1]
                if (date !== todayStr) {
                    notifiedTasks.value.delete(key)
                    changed = true
                }
            }
        })
        if (changed) {
            localStorage.setItem(
                'notified_calendar_tasks',
                JSON.stringify([...notifiedTasks.value])
            )
        }
    }

    const checkTasksAndNotify = () => {
        const now = new Date()

        // Формат даты: DD.MM.YYYY
        const day = now.getDate().toString().padStart(2, '0')
        const month = (now.getMonth() + 1).toString().padStart(2, '0')
        const year = now.getFullYear()
        const todayStr = `${day}.${month}.${year}`

        // Очищаем вчерашние уведомления при смене дня
        cleanOldNotifiedTasks(todayStr)

        // Формат времени: HH:mm
        const hh = now.getHours().toString().padStart(2, '0')
        const mm = now.getMinutes().toString().padStart(2, '0')
        const currentTimeStr = `${hh}:${mm}`

        if (!taskStore.tasks || taskStore.tasks.length === 0) {
            return
        }

        taskStore.tasks.forEach((task) => {
            if (!task.id || !task.date || !task.time || task.direction === 'happy') {
                return
            }

            // Очищаем время до классического HH:mm
            const taskTimeClean = task.time.substring(0, 5).trim()

            const notificationKey = `${task.id}|${todayStr}`

            const dateMatch = normalizeDateToISO(task.date) === normalizeDateToISO(todayStr)

            // Если задача добавлена/обновлена прямо сейчас
            if (task.justAdded) {
                delete task.justAdded
                // Если задача запланирована на сегодня на текущее или прошедшее время, превентивно отмечаем её как отправленную
                if (dateMatch && taskTimeClean <= currentTimeStr) {
                    notifiedTasks.value.add(notificationKey)
                    localStorage.setItem(
                        'notified_calendar_tasks',
                        JSON.stringify([...notifiedTasks.value])
                    )
                }
            }

            const timeMatch = taskTimeClean === currentTimeStr
            const alreadyNotified = notifiedTasks.value.has(notificationKey)

            // Если дата совпадает, время совпадает, и мы еще не отправляли это уведомление сегодня
            if (dateMatch && timeMatch && !alreadyNotified) {
                notifiedTasks.value.add(notificationKey)
                localStorage.setItem(
                    'notified_calendar_tasks',
                    JSON.stringify([...notifiedTasks.value])
                )

                const translateType = {
                    task: 'Задача',
                    note: 'Заметка'
                }
                const typeLabel = translateType[task.direction] || 'Событие'

                showNotification(
                    `${typeLabel}: ${task.description.substring(0, 45)}${task.description.length > 45 ? '...' : ''}`,
                    `Запланировано на сегодня в ${taskTimeClean}`,
                    task.id
                )
            }
        })
    }

    const scheduleNextCheck = () => {
        if (checkTimeout) {
            clearTimeout(checkTimeout)
        }

        const now = new Date()
        // Рассчитываем миллисекунды до следующей минуты + буфер в 500мс для гарантированного перехода
        const msUntilNextMinute = (60 - now.getSeconds()) * 1000 - now.getMilliseconds() + 500

        checkTimeout = setTimeout(() => {
            checkTasksAndNotify()
            scheduleNextCheck()
        }, msUntilNextMinute)
    }

    const startListening = () => {
        if (checkTimeout) return

        // Загрузка сохраненных уведомлений из localStorage
        try {
            const saved = JSON.parse(localStorage.getItem('notified_calendar_tasks') || '[]')
            notifiedTasks.value = new Set(saved)
        } catch {
            notifiedTasks.value = new Set()
        }

        // Запуск первой проверки
        checkTasksAndNotify()

        // Планируем следующую проверку ровно в момент смены минуты
        scheduleNextCheck()
    }

    let debounceTimer = null

    const stopListening = () => {
        if (checkTimeout) {
            clearTimeout(checkTimeout)
            checkTimeout = null
        }
        if (debounceTimer) {
            clearTimeout(debounceTimer)
            debounceTimer = null
        }
        chimeTimeouts.forEach((timeoutId) => clearTimeout(timeoutId))
        chimeTimeouts.clear()
    }

    watch(
        () => taskStore.tasks,
        () => {
            if (checkTimeout) {
                if (debounceTimer) {
                    clearTimeout(debounceTimer)
                }
                debounceTimer = setTimeout(() => {
                    checkTasksAndNotify()
                }, 1000)
            }
        },
        { deep: true }
    )

    onMounted(() => {
        updatePermissionStatus()
    })

    return {
        permissionStatus,
        isSupported,
        requestPermission,
        startListening,
        stopListening,
        checkTasksAndNotify
    }
}
