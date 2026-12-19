import { isStudentAccount } from '@/features/auth/lib/roleLabels.js'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { createDeduplicatedLoader } from '../lib/deduplicateRequest.js'
import { useUserStore } from '@/features/student/stores/userStore.js'

const FETCH_INTERVAL = 30000 // 30 seconds

export const useAttendanceStore = defineStore('attendanceStore', () => {
    const attendance = ref([])
    const currentLessonId = ref(null)
    const trainers = ref([])
    const records = ref({})
    const userGroup = ref(null)
    const lastFetchTime = ref(0)

    const loadAttendance = createDeduplicatedLoader(attendance, async () => {
        const response = await api.get(apiConfig.attendance)
        const data = unwrapApiData(response, response?.data?.data || [])
        if (Array.isArray(data)) return data
        if (data && Array.isArray(data.data)) return data.data
        return []
    })

    const loadTrainers = createDeduplicatedLoader(trainers, async () => {
        const response = await api.get(apiConfig.trainers)
        const data = unwrapApiData(response, response?.data?.data || [])
        if (Array.isArray(data)) return data
        if (data && Array.isArray(data.data)) return data.data
        return []
    })

    const loadLessonAttendance = async (lessonId) => {
        if (!lessonId) {
            attendance.value = []
            currentLessonId.value = null
            return []
        }
        const requestedLessonId = Number(lessonId)
        currentLessonId.value = requestedLessonId
        try {
            const response = await api.get(apiConfig.lessonAttendance(lessonId))
            const data = unwrapApiData(response)
            const records = data?.attendance ?? data?.data ?? data
            const loaded = Array.isArray(records) ? records : []
            if (currentLessonId.value === requestedLessonId) attendance.value = loaded
            return loaded
        } catch (error) {
            if (currentLessonId.value === requestedLessonId) attendance.value = []
            throw error
        }
    }

    const saveLessonAttendance = async (lessonId, recordsList) => {
        if (!lessonId) return null
        try {
            const payload = {
                records: Array.isArray(recordsList) ? recordsList : [recordsList]
            }
            const response = await api.put(apiConfig.saveLessonAttendance(lessonId), payload)
            const result = response.data
            if (result && result.success !== false) {
                await loadLessonAttendance(lessonId).catch(() => {})
            }
            return {
                ...result,
                sentCount: payload.records.length,
                data: result.data?.data ?? result.data
            }
        } catch (error) {
            return {
                success: false,
                message: getApiErrorMessage(error, 'Ошибка сохранения посещаемости.')
            }
        }
    }

    const submitAttendance = async (recordsList, lessonId = null) => {
        const lid = lessonId || currentLessonId.value || recordsList?.[0]?.lesson_id
        if (lid) {
            return saveLessonAttendance(lid, recordsList)
        }
        return null
    }

    const loadStudentAttendance = async () => {
        attendance.value = []
        userGroup.value = null
        try {
            const response = await api.post(apiConfig.getAttendanceLoginUser, {})
            const data = unwrapApiData(response, response?.data?.data || [])
            attendance.value = Array.isArray(data)
                ? data
                : data && Array.isArray(data.data)
                  ? data.data
                  : []
            userGroup.value = data?.group ?? response.data?.group ?? null
        } catch (error) {
            void error
        }
    }

    const submitRestorative = async (payload) => {
        try {
            const response = await api.post(apiConfig.addRestorative, payload)
            const data = unwrapApiData(response)?.data
            if (!response.data?.success || !Array.isArray(data)) {
                return {
                    success: false,
                    message: 'Не удалось сохранить восстановительные занятия.'
                }
            }

            const saved = new Map(data.map((record) => [Number(record.id), record]))
            attendance.value = attendance.value.map((record) => ({
                ...record,
                ...saved.get(Number(record.id))
            }))
            return { success: true, savedIds: Array.from(saved.keys()) }
        } catch (error) {
            return {
                success: false,
                message: getApiErrorMessage(
                    error,
                    'Не удалось сохранить восстановительные занятия.'
                )
            }
        }
    }

    const fetchRecords = async (trainerId, userId) => {
        try {
            const response = await api.post(apiConfig.recordsSelect, {
                trainerId,
                userId
            })
            if (response.data.success) {
                if (!records.value[userId]) {
                    records.value[userId] = {}
                }
                records.value[userId][trainerId] =
                    response.data.data?.data ?? response.data.data ?? {}
            } else {
                if (!records.value[userId]) {
                    records.value[userId] = {}
                }
                records.value[userId][trainerId] = null
            }
        } catch (error) {
            void error
        }
    }

    const deleteAttendanceRecord = async (attendanceId) => {
        if (!attendanceId) {
            return { success: false, message: 'Не указана запись посещаемости.' }
        }
        try {
            const response = await api.delete(apiConfig.deleteAttendanceRecord(attendanceId))
            const result = response?.data
            if (result && result.success === false) {
                return {
                    success: false,
                    message: getApiErrorMessage(response, 'Не удалось удалить запись посещаемости.'),
                    data: result
                }
            }

            const idStr = String(attendanceId)
            attendance.value = attendance.value.filter(
                (record) => String(record?.id) !== idStr
            )

            const nextRecords = {}
            Object.entries(records.value || {}).forEach(([userId, byTrainer]) => {
                if (!byTrainer || typeof byTrainer !== 'object') {
                    nextRecords[userId] = byTrainer
                    return
                }
                const nextByTrainer = {}
                Object.entries(byTrainer).forEach(([trainerId, value]) => {
                    if (Array.isArray(value)) {
                        nextByTrainer[trainerId] = value.filter(
                            (item) => String(item?.id) !== idStr
                        )
                    } else if (value && typeof value === 'object') {
                        if (String(value.id) === idStr) return
                        const cleaned = {}
                        Object.entries(value).forEach(([key, item]) => {
                            if (key === idStr) return
                            if (
                                item &&
                                typeof item === 'object' &&
                                !Array.isArray(item) &&
                                String(item.id) === idStr
                            ) {
                                return
                            }
                            cleaned[key] = item
                        })
                        nextByTrainer[trainerId] = cleaned
                    } else if (String(trainerId) !== idStr) {
                        nextByTrainer[trainerId] = value
                    }
                })
                nextRecords[userId] = nextByTrainer
            })
            records.value = nextRecords

            return {
                success: true,
                message:
                    result?.message ||
                    result?.data?.message ||
                    'Запись посещаемости удалена.',
                data: result
            }
        } catch (error) {
            return {
                success: false,
                message: getApiErrorMessage(error, 'Не удалось удалить запись посещаемости.')
            }
        }
    }

    const refreshNavigationStats = async (force = false) => {
        const userStore = useUserStore()
        if (!userStore.isAuthenticated || !userStore.user?.id) {
            return
        }
        const role = userStore.user?.role
        if (isStudentAccount(userStore.user) || role === 'parent') {
            return
        }

        const now = Date.now()
        if (!force && now - lastFetchTime.value < FETCH_INTERVAL) {
            return
        }

        lastFetchTime.value = now
        try {
            await loadAttendance(true)
        } catch {
            // Network errors are handled by the API layer; navigation stats are best-effort
        }
    }

    const resetLocalState = () => {
        attendance.value = []
        currentLessonId.value = null
        trainers.value = []
        records.value = {}
        userGroup.value = null
        lastFetchTime.value = 0
        loadAttendance.reset()
        loadTrainers.reset()
    }

    return {
        attendance,
        currentLessonId,
        trainers,
        records,
        userGroup,
        loadAttendance,
        loadTrainers,
        loadLessonAttendance,
        saveLessonAttendance,
        submitAttendance,
        loadStudentAttendance,
        submitRestorative,
        fetchRecords,
        deleteAttendanceRecord,
        refreshNavigationStats,
        resetLocalState
    }
})
