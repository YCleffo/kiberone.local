import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { createDeduplicatedLoader } from '../lib/deduplicateRequest.js'

const extractStudentsArray = (response) => {
    const data = unwrapApiData(response, response?.data?.data || [])
    if (Array.isArray(data)) return data
    if (data && Array.isArray(data.students)) return data.students
    if (data && Array.isArray(data.data)) return data.data
    return []
}

const studentMutationError = (error, fallback) => ({
    success: false,
    errors: error?.response?.data?.error?.fields,
    message: getApiErrorMessage(error, fallback)
})

const buildStudentGroupPayload = (student, groupId) => {
    const resolvedGroupId =
        groupId === undefined || groupId === null
            ? Number(student.current_membership?.group_id) || 0
            : Math.max(0, Number(groupId) || 0)

    return {
        first_name: student.first_name || '',
        last_name: student.last_name || '',
        birthdate: student.birthdate || '',
        group_id: resolvedGroupId,
        status: student.status || '',
        contract: student.contract || '',
        full_name_of_parents: student.full_name_of_parents || '',
        phone_number: student.phone_number || '',
        email: student.email || '',
        password: ''
    }
}

export const useStudentDirectoryStore = defineStore('studentDirectoryStore', () => {
    const students = ref([])
    const currentStudent = ref(null)

    const loadStudents = createDeduplicatedLoader(students, async () => {
        const response = await api.get(apiConfig.users, { suppressErrorModal: true })
        return extractStudentsArray(response)
    })

    const setCurrentStudent = (student) => {
        currentStudent.value = student
    }

    const groupAllStudentCounts = computed(() => students.value.length)

    const getStudentGroupId = (student) => student?.current_membership?.group_id ?? null

    const groupStudentCounts = computed(() => {
        const counts = {}
        students.value.forEach((student) => {
            const groupId = getStudentGroupId(student)
            if (!groupId) return
            counts[groupId] = (counts[groupId] || 0) + 1
        })
        return counts
    })

    const addStudent = async (student) => {
        try {
            const response = await api.post(apiConfig.addStudent, student, { suppressErrorModal: true })
            const result = response.data
            if (result.success) await loadStudents(true).catch(() => {})
            return result
        } catch (error) {
            return studentMutationError(error, 'Не удалось добавить ученика.')
        }
    }

    const updateStudent = async (updatedStudent, userId, options = {}) => {
        const { reload = true } = options

        try {
            const response = await api.post(
                `${apiConfig.updateStudent}?id=${userId}`,
                updatedStudent,
                { suppressErrorModal: true }
            )
            const result = response.data

            if (result.success && reload) {
                await loadStudents(true).catch(() => {})
                if (Number(currentStudent.value?.id) === Number(userId)) {
                    currentStudent.value = students.value.find(item => Number(item.id) === Number(userId)) || currentStudent.value
                }
            }

            return result
        } catch (error) {
            return studentMutationError(error, 'Не удалось обновить ученика.')
        }
    }

    const updateStudents = async (studentIds, patch = {}) => {
        const ids = new Set(
            (Array.isArray(studentIds) ? studentIds : [])
                .map((id) => Number(id))
                .filter((id) => Number.isFinite(id) && id > 0)
        )

        const targetStudents = students.value.filter((student) => ids.has(Number(student.id)))
        if (targetStudents.length === 0) {
            return { success: false, message: 'Ученики не выбраны.' }
        }

        try {
            const results = await Promise.all(
                targetStudents.map((student) =>
                    updateStudent(
                        {
                            ...buildStudentGroupPayload(
                                student,
                                student.current_membership?.group_id
                            ),
                            ...patch
                        },
                        student.id,
                        { reload: false }
                    )
                )
            )

            await loadStudents(true)

            const failedCount = results.filter((result) => !result?.success).length
            if (failedCount > 0) {
                return {
                    success: false,
                    message: `Не удалось обновить учеников: ${failedCount}.`
                }
            }

            return { success: true, updated: targetStudents.length }
        } catch {
            await loadStudents(true)
            return { success: false, message: 'Ошибка сети или сервера.' }
        }
    }

    const updateStudentsGroup = async (studentIds, groupId) => {
        return updateStudents(studentIds, {
            group_id: Math.max(0, Number(groupId) || 0)
        })
    }

    const updateStudentsStatus = async (studentIds, status) => {
        return updateStudents(studentIds, { status })
    }

    const updateStudentsContract = async (studentIds, contract) => {
        return updateStudents(studentIds, { contract })
    }

    const removeStudent = async (studentId, options = {}) => {
        const { reload = true } = options

        try {
            const response = await api.delete(`${apiConfig.delStudent}?id=${studentId}`, {
                suppressErrorModal: true
            })
            if (response.data.success && reload) {
                await loadStudents(true).catch(() => {})
            }
            return response.data
        } catch (error) {
            return studentMutationError(error, 'Не удалось удалить ученика.')
        }
    }

    const removeStudents = async (studentIds) => {
        const ids = (Array.isArray(studentIds) ? studentIds : [])
            .map((id) => Number(id))
            .filter((id) => Number.isFinite(id) && id > 0)

        if (ids.length === 0) {
            return { success: false, message: 'Ученики не выбраны.' }
        }

        try {
            const results = await Promise.all(ids.map((id) => removeStudent(id, { reload: false })))
            const failedCount = results.filter((result) => !result?.success).length
            await loadStudents(true)

            if (failedCount > 0) {
                return { success: false, message: `Не удалось удалить учеников: ${failedCount}.` }
            }

            return { success: true, deleted: ids.length }
        } catch {
            await loadStudents(true)
            return { success: false, message: 'Ошибка сети или сервера.' }
        }
    }

    const resetLocalState = () => {
        students.value = []
        currentStudent.value = null
        loadStudents.reset()
    }

    return {
        students,
        currentStudent,
        groupAllStudentCounts,
        groupStudentCounts,
        isLoading: loadStudents.loading,
        loadError: loadStudents.error,
        loadStudents,
        setCurrentStudent,
        addStudent,
        updateStudent,
        updateStudents,
        updateStudentsGroup,
        updateStudentsStatus,
        updateStudentsContract,
        removeStudent,
        removeStudents,
        resetLocalState
    }
})
