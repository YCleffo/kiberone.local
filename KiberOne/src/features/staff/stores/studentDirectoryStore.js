import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { createDeduplicatedLoader } from '../lib/deduplicateRequest.js'
import { useGroupsStore } from './groupsStore.js'

const extractStudentsArray = (response) => {
    const data = unwrapApiData(response, response?.data?.data || [])
    if (Array.isArray(data)) return data
    if (data && Array.isArray(data.students)) return data.students
    if (data && Array.isArray(data.data)) return data.data
    return []
}

const buildStudentGroupPayload = (student, groupId) => ({
    first_name: student.first_name || '',
    last_name: student.last_name || '',
    birthdate: student.birthdate || '',
    group_id:
        Number(groupId) > 0 ? Number(groupId) : Number(student.current_membership?.group_id) || 0,
    status: student.status || '',
    contract: student.contract || '',
    full_name_of_parents: student.full_name_of_parents || '',
    phone_number: student.phone_number || '',
    email: student.email || '',
    password: ''
})

export const useStudentDirectoryStore = defineStore('studentDirectoryStore', () => {
    const students = ref([])
    const currentStudent = ref(null)

    const loadStudents = createDeduplicatedLoader(students, async () => {
        const response = await api.get(apiConfig.users)
        return extractStudentsArray(response)
    })

    const loadGroup = async (groupId, selectedDate) => {
        students.value = []
        try {
            const response = await api.get(apiConfig.users, {
                params: {
                    group_id: groupId,
                    date: selectedDate
                }
            })
            students.value = extractStudentsArray(response)
        } catch (error) {
            void error
        }
    }

    const setCurrentStudent = (student) => {
        currentStudent.value = student
    }

    const groupAllStudentCounts = computed(() => students.value.length)

    const getStudentGroupId = (student) => student?.current_membership?.group_id ?? null

    const groupStudentCounts = computed(() => {
        const groupsStore = useGroupsStore()
        const counts = {}
        groupsStore.groups.forEach((group) => {
            counts[group.id] = students.value.filter(
                (student) => Number(getStudentGroupId(student)) === Number(group.id)
            ).length
        })
        return counts
    })

    const group_id_student_counts = computed(() => {
        const counts = {}
        students.value.forEach((student) => {
            const gid = getStudentGroupId(student)
            if (gid) {
                if (!counts[gid]) {
                    counts[gid] = 0
                }
                counts[gid]++
            }
        })
        return counts
    })

    const addStudent = async (student) => {
        try {
            const response = await api.post(apiConfig.addStudent, student)
            const result = response.data
            await loadStudents(true)
            return result
        } catch (error) {
            void error
            return null
        }
    }

    const updateStudent = async (updatedStudent, userId, options = {}) => {
        const { reload = true } = options

        try {
            const response = await api.post(
                `${apiConfig.updateStudent}?id=${userId}`,
                updatedStudent
            )
            const result = response.data

            if (result.success && reload) {
                await loadStudents(true)
            }

            return result
        } catch (error) {
            void error
            return null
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
        const ids = (Array.isArray(studentIds) ? studentIds : []).map((id) => Number(id))
        try {
            await Promise.all(
                ids.map((id) =>
                    api
                        .post(apiConfig.transferStudent, {
                            student_id: id,
                            to_group_id: Number(groupId)
                        })
                        .catch(() => null)
                )
            )
            await loadStudents(true)
            return { success: true, updated: ids.length }
        } catch {
            await loadStudents(true)
            return { success: false, message: 'Ошибка при переводе учеников.' }
        }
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
            const response = await api.delete(`${apiConfig.delStudent}?id=${studentId}`)
            if (response.data.success && reload) {
                await loadStudents(true)
            }
            return response.data
        } catch (error) {
            void error
            return { success: false, message: 'Ошибка сети или сервера.' }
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
    }

    return {
        students,
        currentStudent,
        groupAllStudentCounts,
        groupStudentCounts,
        group_id_student_counts,
        loadStudents,
        loadGroup,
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
