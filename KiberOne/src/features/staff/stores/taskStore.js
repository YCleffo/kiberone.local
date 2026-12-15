import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'

export const useTaskStore = defineStore('taskStore', () => {
    const tasks = ref([])
    const currentTask = ref(null)
    const selectedDate = ref(null)
    const isLoading = ref(false)
    const loadError = ref(null)
    const userStore = useUserStore()
    const errorModalStore = useErrorModalStore()

    // Active filters for the calendar view (reactive state, not recreated on each call)
    const activeFilters = ref({
        'Дни рождения': true,
        Задачи: true,
        Заметки: true
    })

    // AbortController tracking for request sequencing
    let loadTasksController = null
    let birthdayGeneration = 0
    const birthdayControllers = new Set()
    const birthdayTasksById = new Map()
    const loadedBirthdayMonths = new Set()
    const pendingBirthdayMonths = new Set()
    let lastRequestedBirthdayMonths = []
    let regularTasksLoaded = false

    const monthKey = (year, month) => `${year}-${String(month + 1).padStart(2, '0')}`

    const formatDateYmd = (date) => {
        const year = date.getFullYear()
        const month = String(date.getMonth() + 1).padStart(2, '0')
        const day = String(date.getDate()).padStart(2, '0')
        return `${year}-${month}-${day}`
    }

    const normalizeMonthDescriptor = (input) => {
        if (input instanceof Date && !Number.isNaN(input.getTime())) {
            return { year: input.getFullYear(), month: input.getMonth() }
        }
        if (input && typeof input === 'object') {
            const year = Number(input.year)
            const month = Number(input.month)
            if (Number.isFinite(year) && Number.isFinite(month)) {
                return { year, month }
            }
        }
        return null
    }

    const normalizeBirthdayTask = (task, idx) => ({
        ...task,
        id:
            task.id ??
            (task.user_id
                ? `birthday-${task.user_id}-${task.date}`
                : `birthday-${task.date}-${task.time}-${task.description || idx}`)
    })

    const applyBirthdayTasks = () => {
        const existingNonBirthday = tasks.value.filter((task) => task.direction !== 'happy')
        const seenIds = new Set(existingNonBirthday.map((task) => task.id))
        const birthdayTasks = [...birthdayTasksById.values()].filter(
            (task) => !seenIds.has(task.id)
        )
        tasks.value = [...existingNonBirthday, ...birthdayTasks]
    }

    const resetBirthdayCache = () => {
        birthdayGeneration += 1
        birthdayControllers.forEach((controller) => {
            try {
                controller.abort()
            } catch {
                // ignore
            }
        })
        birthdayControllers.clear()
        birthdayTasksById.clear()
        loadedBirthdayMonths.clear()
        pendingBirthdayMonths.clear()
    }

    const ensureBirthdayMonths = async (months) => {
        const normalized = []
        const seenKeys = new Set()
        for (const input of Array.isArray(months) ? months : [months]) {
            const descriptor = normalizeMonthDescriptor(input)
            if (!descriptor) continue
            const key = monthKey(descriptor.year, descriptor.month)
            if (seenKeys.has(key)) continue
            seenKeys.add(key)
            normalized.push(descriptor)
        }
        if (!normalized.length) return

        lastRequestedBirthdayMonths = normalized
        const missing = normalized.filter(({ year, month }) => {
            const key = monthKey(year, month)
            return !loadedBirthdayMonths.has(key) && !pendingBirthdayMonths.has(key)
        })
        if (!missing.length) return

        missing.forEach(({ year, month }) => pendingBirthdayMonths.add(monthKey(year, month)))
        const sorted = [...missing].sort((a, b) => a.year - b.year || a.month - b.month)
        const startMonth = sorted[0]
        const endMonth = sorted[sorted.length - 1]
        const startDate = new Date(startMonth.year, startMonth.month, 1)
        const endDate = new Date(endMonth.year, endMonth.month + 1, 0)

        const controller = new AbortController()
        birthdayControllers.add(controller)
        const generation = birthdayGeneration

        try {
            const response = await api.get(apiConfig.getBirthdays, {
                params: {
                    start_date: formatDateYmd(startDate),
                    end_date: formatDateYmd(endDate)
                },
                signal: controller.signal
            })

            if (generation !== birthdayGeneration) return

            if (response?.data?.success) {
                const rawData = response.data.data
                const rawBirthdays = response.data.tasks || (rawData && rawData.tasks) || []
                rawBirthdays.forEach((task, idx) => {
                    const normalizedTask = normalizeBirthdayTask(task, idx)
                    birthdayTasksById.set(normalizedTask.id, normalizedTask)
                })
                normalized.forEach(({ year, month }) => {
                    loadedBirthdayMonths.add(monthKey(year, month))
                })
                applyBirthdayTasks()
            }
        } catch (error) {
            if (
                error?.name === 'CanceledError' ||
                controller.signal.aborted ||
                generation !== birthdayGeneration
            ) {
                return
            }
            void error
        } finally {
            missing.forEach(({ year, month }) => pendingBirthdayMonths.delete(monthKey(year, month)))
            birthdayControllers.delete(controller)
        }
    }

    const fetchBirthdayTasks = async (startDate = null, endDate = null) => {
        if (startDate && endDate) {
            const start = new Date(startDate)
            const end = new Date(endDate)
            if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) return
            const months = []
            const cursor = new Date(start.getFullYear(), start.getMonth(), 1)
            const last = new Date(end.getFullYear(), end.getMonth(), 1)
            while (cursor <= last) {
                months.push({ year: cursor.getFullYear(), month: cursor.getMonth() })
                cursor.setMonth(cursor.getMonth() + 1)
            }
            await ensureBirthdayMonths(months)
            return
        }

        const now = new Date()
        await ensureBirthdayMonths([{ year: now.getFullYear(), month: now.getMonth() }])
    }

    const setSelectedDate = (date) => {
        selectedDate.value = date
    }

    const setFilter = (filterName, value) => {
        activeFilters.value[filterName] = value
    }

    const loadTasks = async (force = false) => {
        if (!force && regularTasksLoaded) return
        // Cancel any previous in-flight loadTasks request
        if (loadTasksController) {
            loadTasksController.abort()
        }
        loadTasksController = new AbortController()
        const { signal } = loadTasksController

        const refreshMonths = force ? [...lastRequestedBirthdayMonths] : []
        if (force) {
            resetBirthdayCache()
        }

        isLoading.value = true
        loadError.value = null

        try {
            const adminId = userStore.user?.id || null
            const response = await api.post(
                apiConfig.loadTask,
                {
                    admin_id: adminId
                },
                { signal }
            )

            const rawData = response.data?.data
            const data = Array.isArray(rawData)
                ? rawData
                : rawData && Array.isArray(rawData.data)
                  ? rawData.data
                  : rawData && Array.isArray(rawData.tasks)
                    ? rawData.tasks
                    : response.data?.tasks || []
            const regularTasks = (Array.isArray(data) ? data : []).filter(
                (task) => task?.direction !== 'happy'
            )
            tasks.value = regularTasks
            regularTasksLoaded = true

            if (force) {
                const months = refreshMonths.length
                    ? refreshMonths
                    : [
                          {
                              year: new Date().getFullYear(),
                              month: new Date().getMonth()
                          }
                      ]
                await ensureBirthdayMonths(months)
            } else if (!lastRequestedBirthdayMonths.length) {
                const now = new Date()
                await ensureBirthdayMonths([{ year: now.getFullYear(), month: now.getMonth() }])
            } else {
                applyBirthdayTasks()
            }
        } catch (error) {
            if (error?.name === 'CanceledError' || signal.aborted) return
            loadError.value = error
            errorModalStore.openErrorModal('Ошибка загрузки задач')
        } finally {
            isLoading.value = false
        }
    }

    const setCurrentTask = (task) => {
        currentTask.value = task
        return currentTask.value
    }

    const loadCurrentTask = (taskId) => {
        const task = tasks.value.find((t) => t.id === taskId)
        currentTask.value = task || null
    }

    const removeTask = async (taskId) => {
        const previousTasks = [...tasks.value]
        try {
            await api.delete(`${apiConfig.delTask}?id=${taskId}`)
            await loadTasks(true)
        } catch (error) {
            tasks.value = previousTasks
            errorModalStore.openErrorModal('Ошибка удаления задачи')
            throw error
        }
    }

    const updateTask = async (updatedTask, taskId) => {
        try {
            const response = await api.post(`${apiConfig.updateTask}?id=${taskId}`, updatedTask)
            const result = response.data

            if (result?.success || result?.status === 'success') {
                const index = tasks.value.findIndex((task) => task.id === taskId)
                if (index !== -1) {
                    const task = result.task ||
                        result.data?.task ||
                        (result.data && typeof result.data === 'object' ? result.data : null) || {
                            ...tasks.value[index],
                            ...updatedTask
                        }
                    if (task && typeof task === 'object') {
                        task.justAdded = true
                        tasks.value[index] = task
                    }
                }
            }

            return result
        } catch (error) {
            errorModalStore.openErrorModal('Ошибка обновления задачи')
            throw error
        }
    }

    const addTask = async (newTask) => {
        try {
            const response = await api.post(apiConfig.addTask, newTask)

            const result = response.data

            const task = result?.task || result?.data?.task
            if (task) {
                task.justAdded = true
                tasks.value.push(task)
            }
            return result
        } catch (error) {
            errorModalStore.openErrorModal('Ошибка добавления задачи')
            throw error
        }
    }

    const filteredTasks = computed(() => {
        return tasks.value.filter((task) => {
            if (activeFilters.value['Дни рождения'] && task.direction === 'happy') return true
            if (activeFilters.value['Задачи'] && task.direction === 'task') return true
            if (activeFilters.value['Заметки'] && task.direction === 'note') return true
            return false
        })
    })

    const resetLocalState = () => {
        if (loadTasksController) {
            loadTasksController.abort()
            loadTasksController = null
        }
        resetBirthdayCache()
        lastRequestedBirthdayMonths = []
        regularTasksLoaded = false
        tasks.value = []
        currentTask.value = null
        selectedDate.value = null
        isLoading.value = false
        loadError.value = null
        activeFilters.value = {
            'Дни рождения': true,
            Задачи: true,
            Заметки: true
        }
    }

    return {
        tasks,
        isLoading,
        loadError,
        activeFilters,
        loadTasks,
        addTask,
        updateTask,
        setCurrentTask,
        currentTask,
        loadCurrentTask,
        selectedDate,
        removeTask,
        fetchBirthdayTasks,
        ensureBirthdayMonths,
        setSelectedDate,
        filteredTasks,
        setFilter,
        resetLocalState
    }
})
