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
    let birthdayController = null

    const setSelectedDate = (date) => {
        selectedDate.value = date
    }

    const setFilter = (filterName, value) => {
        activeFilters.value[filterName] = value
    }

    const loadTasks = async (force = false) => {
        if (!force && tasks.value && tasks.value.length > 0) return
        // Cancel any previous in-flight loadTasks request
        if (loadTasksController) {
            loadTasksController.abort()
        }
        loadTasksController = new AbortController()
        const { signal } = loadTasksController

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
            tasks.value = Array.isArray(data) ? data : []
            await fetchBirthdayTasks()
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

    const fetchBirthdayTasks = async () => {
        // Cancel any previous in-flight birthday request
        if (birthdayController) {
            birthdayController.abort()
        }
        birthdayController = new AbortController()
        const { signal } = birthdayController

        try {
            const response = await api.get(apiConfig.getBirthdays, { signal })
            if (response.data.success) {
                const rawData = response.data.data
                const rawBirthdays = response.data.tasks || (rawData && rawData.tasks) || []
                const birthdayTasks = rawBirthdays.map((t, idx) => ({
                    ...t,
                    id:
                        t.id ??
                        (t.user_id
                            ? `birthday-${t.user_id}`
                            : `birthday-${t.date}-${t.time}-${t.description || idx}`)
                }))
                // Remove old birthday tasks and add new ones (dedupe by id)
                const existingNonBirthday = tasks.value.filter((task) => task.direction !== 'happy')
                const seenIds = new Set(existingNonBirthday.map((t) => t.id))
                const uniqueBirthdays = birthdayTasks.filter((t) => !seenIds.has(t.id))
                tasks.value = [...existingNonBirthday, ...uniqueBirthdays]
            }
        } catch (error) {
            if (error?.name === 'CanceledError' || signal.aborted) return
            void error
        }
    }

    const resetLocalState = () => {
        if (loadTasksController) {
            loadTasksController.abort()
            loadTasksController = null
        }
        if (birthdayController) {
            birthdayController.abort()
            birthdayController = null
        }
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
        setSelectedDate,
        filteredTasks,
        setFilter,
        resetLocalState
    }
})
