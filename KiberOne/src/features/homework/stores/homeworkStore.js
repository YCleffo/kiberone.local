import { isStudentAccount } from '@/features/auth/lib/roleLabels.js'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import {
    unwrapApiData,
    isSuccessfulResponse,
    getApiErrorMessage
} from '@/shared/lib/http/apiHelpers.js'

const submissionLabels = {
    not_submitted: '',
    submitted: 'pending',
    in_review: 'pending',
    revision_required: 'rejected'
}

export const useHomeworkStore = defineStore('homework', () => {
    const errorModalStore = useErrorModalStore()
    const toastStore = useToastStore()
    const userStore = useUserStore()
    const parentStore = useParentStore()

    const homeworks = ref([])
    const isLoading = ref(false)

    const normalizeAttachments = (attachments) =>
        Array.isArray(attachments)
            ? attachments.filter((attachment) => attachment && attachment.url)
            : []

    const normalizeSubmission = (submission) => {
        if (!submission) return submission
        const attachments = normalizeAttachments(submission.attachments)
        return {
            ...submission,
            status: submissionLabels[submission.status] ?? submission.status,
            attachments,
            attached_file: attachments[0]?.url || submission.attached_file || null
        }
    }

    const normalizeHomework = (homework) => {
        const attachments = normalizeAttachments(homework.attachments)
        return {
            ...homework,
            attachments,
            attached_file: attachments[0]?.url || homework.attached_file || null,
            submission: normalizeSubmission(homework.submission)
        }
    }

    const fetchHomeworks = async (force = false) => {
        if (!force && homeworks.value && homeworks.value.length > 0) return
        isLoading.value = true
        try {
            let url = apiConfig.homeworkIndex
            const requestConfig = {}
            if (parentStore.isAuthenticated) {
                url = apiConfig.homeworkIndexParent
                requestConfig.withStudentContext = true
            } else if (isStudentAccount(userStore.user)) {
                url = apiConfig.homeworkIndexStudent
            }
            const response = await api.get(url, requestConfig)
            const payload = unwrapApiData(response)
            if (isSuccessfulResponse(response)) {
                const list = Array.isArray(payload)
                    ? payload
                    : payload?.homeworks || response?.data?.homeworks || []
                homeworks.value = list.map(normalizeHomework)
            }
        } catch (error) {
            void error
        } finally {
            isLoading.value = false
        }
    }

    const createHomework = async (hwData, onUploadProgress = null) => {
        try {
            const config = {}
            if (onUploadProgress) {
                config.onUploadProgress = onUploadProgress
            }
            const response = await api.post(apiConfig.homeworkCreate, hwData, config)
            if (isSuccessfulResponse(response)) {
                toastStore.addToast({ message: 'Задание успешно создано!' })
                fetchHomeworks(true)
                return true
            } else {
                errorModalStore.openErrorModal(getApiErrorMessage(response, 'Ошибка создания ДЗ'))
                return false
            }
        } catch (error) {
            errorModalStore.openErrorModal(getApiErrorMessage(error, 'Ошибка сети при создании ДЗ'))
            return false
        }
    }

    const updateHomework = async (homeworkId, hwData, onUploadProgress = null) => {
        try {
            const config = {}
            if (onUploadProgress) {
                config.onUploadProgress = onUploadProgress
            }
            const response = await api.post(apiConfig.homeworkUpdate(homeworkId), hwData, config)
            if (isSuccessfulResponse(response)) {
                toastStore.addToast({ message: 'Задание успешно обновлено!' })
                fetchHomeworks(true)
                return true
            } else {
                errorModalStore.openErrorModal(
                    getApiErrorMessage(response, 'Ошибка обновления ДЗ')
                )
                return false
            }
        } catch (error) {
            errorModalStore.openErrorModal(
                getApiErrorMessage(error, 'Ошибка сети при обновлении ДЗ')
            )
            return false
        }
    }

    const deleteSubmission = async (submissionId) => {
        try {
            const response = await api.delete(apiConfig.deleteHomeworkSubmission(submissionId))
            if (isSuccessfulResponse(response)) {
                toastStore.addToast({ message: 'Ответ успешно удалён!' })
                await fetchHomeworks(true)
                return true
            } else {
                errorModalStore.openErrorModal(
                    getApiErrorMessage(response, 'Ошибка при удалении ответа')
                )
                return false
            }
        } catch (error) {
            errorModalStore.openErrorModal(
                getApiErrorMessage(error, 'Ошибка сети при удалении ответа')
            )
            return false
        }
    }

    const submitHomework = async (homeworkId, content, file = null, assignmentId = null) => {
        try {
            const formData = new FormData()
            formData.append('homework_id', homeworkId)
            formData.append('content', content)
            if (file) {
                formData.append('file', file)
            }

            const response = await api.post(apiConfig.homeworkSubmit(assignmentId), formData)
            if (isSuccessfulResponse(response)) {
                toastStore.addToast({ message: 'Решение отправлено на проверку!' })
                fetchHomeworks(true)
                return true
            } else {
                errorModalStore.openErrorModal(getApiErrorMessage(response, 'Ошибка отправки'))
                return false
            }
        } catch (error) {
            errorModalStore.openErrorModal(getApiErrorMessage(error, 'Ошибка сети при отправке'))
            return false
        }
    }

    const fetchSubmissions = async (homeworkId) => {
        try {
            const response = await api.get(apiConfig.homeworkSubmissions(homeworkId))
            const payload = unwrapApiData(response)
            if (isSuccessfulResponse(response)) {
                return (payload.submissions || []).map(normalizeSubmission)
            }
            return []
        } catch (error) {
            void error
            return []
        }
    }

    const gradeSubmission = async (submissionId, status, tutorComment) => {
        try {
            const response = await api.post(apiConfig.homeworkGrade(submissionId), {
                status,
                tutor_comment: tutorComment
            })
            if (isSuccessfulResponse(response)) {
                toastStore.addToast({ message: 'Оценка сохранена!' })
                return true
            } else {
                errorModalStore.openErrorModal(getApiErrorMessage(response, 'Ошибка сохранения'))
                return false
            }
        } catch (error) {
            errorModalStore.openErrorModal(getApiErrorMessage(error, 'Ошибка сети'))
            return false
        }
    }

    const deleteHomework = async (homeworkId) => {
        try {
            const response = await api.delete(apiConfig.homeworkDelete(homeworkId))
            if (isSuccessfulResponse(response)) {
                toastStore.addToast({ message: 'Задание успешно удалено!' })
                await fetchHomeworks(true)
                return true
            } else {
                errorModalStore.openErrorModal(
                    getApiErrorMessage(response, 'Ошибка при удалении ДЗ')
                )
                return false
            }
        } catch (error) {
            errorModalStore.openErrorModal(getApiErrorMessage(error, 'Ошибка сети при удалении ДЗ'))
            return false
        }
    }

    const resetLocalState = () => {
        homeworks.value = []
        isLoading.value = false
    }

    return {
        homeworks,
        isLoading,
        fetchHomeworks,
        createHomework,
        updateHomework,
        deleteHomework,
        deleteSubmission,
        submitHomework,
        fetchSubmissions,
        gradeSubmission,
        resetLocalState
    }
})
