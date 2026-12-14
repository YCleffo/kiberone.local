import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import { normalizeProgressPayload } from '@/features/progress/lib/progressHelpers.js'

export const useProgressStore = defineStore('progress', () => {
    const progress = ref(null)
    const isLoading = ref(false)
    const error = ref('')
    let activeRequestId = 0

    const fetchParentProgress = async (studentId) => {
        try {
            return await api.get(apiConfig.progressParent(studentId), { suppressErrorModal: true })
        } catch (error) {
            const status = error?.response?.status
            if (status === 404 || status === 405) {
                return api.get(apiConfig.progressParentQuery, {
                    params: { student_id: studentId },
                    suppressErrorModal: true
                })
            }
            throw error
        }
    }

    const loadProgress = async ({ role = 'student', studentId = null } = {}) => {
        const requestId = ++activeRequestId
        isLoading.value = true
        error.value = ''

        try {
            let response
            if (role === 'parent') {
                if (!studentId) {
                    if (requestId === activeRequestId) {
                        progress.value = null
                        error.value = 'Ребенок не выбран'
                    }
                    return null
                }
                response = await fetchParentProgress(studentId)
            } else {
                response = await api.get(apiConfig.progressStudent, { suppressErrorModal: true })
            }

            if (requestId !== activeRequestId) return progress.value

            const body = response?.data ?? response
            if (body && body.success === false) {
                progress.value = null
                error.value =
                    body.error?.message ||
                    body.message ||
                    'Не удалось загрузить данные об успеваемости.'
                return null
            }

            progress.value = normalizeProgressPayload(body)
            return progress.value
        } catch (err) {
            if (requestId !== activeRequestId) return progress.value
            progress.value = null
            error.value = getApiErrorMessage(
                err,
                'Не удалось загрузить данные об успеваемости.'
            )
            return null
        } finally {
            if (requestId === activeRequestId) {
                isLoading.value = false
            }
        }
    }

    const reset = () => {
        activeRequestId += 1
        progress.value = null
        isLoading.value = false
        error.value = ''
    }

    return {
        progress,
        isLoading,
        error,
        loadProgress,
        reset
    }
})
