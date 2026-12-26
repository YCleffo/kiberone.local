import { isStudentAccount } from '@/shared/lib/roleLabels.js'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { createDeduplicatedLoader } from '../lib/deduplicateRequest.js'
import { useUserStore } from '@/features/student/public/user.js'

const FETCH_INTERVAL = 30000 // 30 seconds

export const useAttendanceStore = defineStore('attendanceStore', () => {
    const attendance = ref([])
    const currentLessonId = ref(null)
    const userGroup = ref(null)
    const studentCyberons = ref(null)
    const studentLoading = ref(false)
    const studentLoadError = ref(false)
    const lastFetchTime = ref(0)

    const loadAttendance = createDeduplicatedLoader(attendance, async () => {
        const response = await api.get(apiConfig.attendance, { suppressErrorModal: true })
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
            const response = await api.get(apiConfig.lessonAttendance(lessonId), { suppressErrorModal: true })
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

    // Общее сохранение посещаемости (POST /staff/attendance/save): тело — список записей.
    const saveAttendance = async (recordsList) => {
        const payload = Array.isArray(recordsList) ? recordsList : [recordsList]
        try {
            const response = await api.post(apiConfig.saveAttendance, payload)
            const result = response.data
            if (result && result.success !== false) {
                await loadAttendance(true).catch(() => {})
                return {
                    ...result,
                    success: true,
                    sentCount: payload.length,
                    data: result.data?.data ?? result.data
                }
            }
            return {
                success: false,
                message: getApiErrorMessage(result, 'Ошибка сохранения посещаемости.')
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
        return saveAttendance(recordsList)
    }

    const loadStudentAttendance = async () => {
        studentLoading.value = true
        studentLoadError.value = false
        attendance.value = []
        userGroup.value = null
        studentCyberons.value = null
        try {
            const response = await api.post(apiConfig.getAttendanceLoginUser, {}, { suppressErrorModal: true })
            const data = unwrapApiData(response, response?.data?.data || [])
            attendance.value = Array.isArray(data)
                ? data
                : data && Array.isArray(data.data)
                  ? data.data
                  : []
            userGroup.value = data?.group ?? response.data?.group ?? null
            studentCyberons.value = data?.cyberons ?? response.data?.cyberons ?? null
        } catch {
            studentLoadError.value = true
        } finally {
            studentLoading.value = false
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
        userGroup.value = null
        studentCyberons.value = null
        lastFetchTime.value = 0
        loadAttendance.reset()
        studentLoading.value = false
        studentLoadError.value = false
    }

    return {
        attendance,
        currentLessonId,
        userGroup,
        loadAttendance,
        loadLessonAttendance,
        saveLessonAttendance,
        saveAttendance,
        submitAttendance,
        loadStudentAttendance,
        studentCyberons,
        studentLoading,
        studentLoadError,
        submitRestorative,
        deleteAttendanceRecord,
        refreshNavigationStats,
        resetLocalState
    }
})
