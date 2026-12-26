import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'

export const useLessonsStore = defineStore('lessonsStore', () => {
    const lessonsByGroupModule = ref({})
    const lessonsByGroup = ref({})
    const currentLesson = ref(null)
    const isLoading = ref(false)
    const groupLoadErrors = ref({})
    const pendingModuleLoads = new Map()
    const pendingGroupLoads = new Map()

    const normalizeList = (response) => {
        const data = unwrapApiData(response, response?.data?.data || [])
        return Array.isArray(data) ? data : data && Array.isArray(data.data) ? data.data : []
    }

    const setCurrentLesson = (lesson) => {
        currentLesson.value = lesson
    }

    const loadLessons = async (groupModuleId, force = false) => {
        if (!groupModuleId) return []
        const gmid = Number(groupModuleId)
        if (!force && lessonsByGroupModule.value[gmid]) {
            return lessonsByGroupModule.value[gmid]
        }
        if (!force && pendingModuleLoads.has(gmid)) {
            return pendingModuleLoads.get(gmid)
        }

        isLoading.value = true
        const request = (async () => {
            try {
                const response = await api.get(apiConfig.groupModuleLessons(gmid))
                const list = normalizeList(response)
                lessonsByGroupModule.value[gmid] = list

                if (
                    list.length > 0 &&
                    (!currentLesson.value || currentLesson.value.group_module_id === gmid)
                ) {
                    currentLesson.value = list[list.length - 1]
                }

                return list
            } catch (error) {
                void error
                return []
            } finally {
                isLoading.value = false
                pendingModuleLoads.delete(gmid)
            }
        })()

        pendingModuleLoads.set(gmid, request)
        return request
    }

    const loadGroupLessons = async (groupId, force = false) => {
        if (!groupId) return []
        const gid = Number(groupId)
        if (!force && lessonsByGroup.value[gid]) {
            return lessonsByGroup.value[gid]
        }
        if (!force && pendingGroupLoads.has(gid)) {
            return pendingGroupLoads.get(gid)
        }

        const request = (async () => {
            try {
                delete groupLoadErrors.value[gid]
                const response = await api.get(apiConfig.groupLessons(gid), { suppressErrorModal: true })
                const list = normalizeList(response)
                lessonsByGroup.value[gid] = list
                return list
            } catch (error) {
                groupLoadErrors.value[gid] = error
                return []
            } finally {
                pendingGroupLoads.delete(gid)
            }
        })()

        pendingGroupLoads.set(gid, request)
        return request
    }

    const invalidateGroupLessons = (groupId = null) => {
        if (groupId) {
            const gid = Number(groupId)
            const next = { ...lessonsByGroup.value }
            delete next[gid]
            lessonsByGroup.value = next
            return
        }
        lessonsByGroup.value = {}
    }

    const createLesson = async (
        groupModuleId,
        { starts_at, ends_at = null, status = null, tutor_id = null }
    ) => {
        const gmid = Number(groupModuleId)
        try {
            const response = await api.post(apiConfig.createGroupModuleLesson(gmid), {
                group_module_id: gmid,
                starts_at,
                ends_at,
                status,
                tutor_id
            })
            if (response.data && response.data.success !== false) {
                invalidateGroupLessons()
                await loadLessons(gmid, true)
                const payload = unwrapApiData(response)
                const created = payload?.data ?? payload
                if (created?.id) {
                    const list = await loadLessons(gmid, true)
                    const matched = list.find((lesson) => Number(lesson.id) === Number(created.id))
                    currentLesson.value = matched || created
                }
            }
            return response.data
        } catch (error) {
            void error
            return null
        }
    }

    const updateLesson = async (lessonId, payload, groupModuleId = null) => {
        try {
            const response = await api.patch(apiConfig.updateLesson(lessonId), payload)
            const gmid = groupModuleId || currentLesson.value?.group_module_id
            if (response.data?.success !== false) {
                invalidateGroupLessons()
                if (gmid) {
                    await loadLessons(gmid, true)
                }
            }
            return response.data
        } catch (error) {
            void error
            return {
                success: false,
                message: error?.response?.data?.message || 'Ошибка сети или сервера.'
            }
        }
    }

    const rescheduleLesson = async (lessonId, payload, groupModuleId = null) => {
        if (!lessonId) {
            return { success: false, message: 'Не указано занятие.' }
        }
        try {
            let response
            try {
                response = await api.patch(apiConfig.lessonReschedule(lessonId), payload)
            } catch (error) {
                const status = error?.response?.status
                if (status === 404 || status === 405) {
                    response = await api.post(apiConfig.lessonReschedule(lessonId), payload)
                } else {
                    throw error
                }
            }
            const gmid = groupModuleId || currentLesson.value?.group_module_id
            if (response.data?.success !== false) {
                invalidateGroupLessons()
                if (gmid) {
                    await loadLessons(gmid, true)
                }
            }
            return response.data
        } catch (error) {
            return {
                success: false,
                message: getApiErrorMessage(error, 'Не удалось перенести занятие.')
            }
        }
    }

    const cancelLessons = async (lessonIds = [], reason = '', groupModuleId = null) => {
        const ids = [
            ...new Set(
                (Array.isArray(lessonIds) ? lessonIds : [lessonIds])
                    .map((id) => Number(id))
                    .filter((id) => Number.isFinite(id) && id > 0)
            )
        ]
        if (ids.length === 0) {
            return { success: false, message: 'Не выбраны занятия для отмены.' }
        }
        const affectedModules = new Set()
        if (groupModuleId) affectedModules.add(Number(groupModuleId))
        Object.entries(lessonsByGroupModule.value).forEach(([gmid, list]) => {
            if (Array.isArray(list) && list.some((lesson) => ids.includes(Number(lesson.id)))) {
                affectedModules.add(Number(gmid))
            }
        })
        try {
            const response = await api.post(apiConfig.cancelLessonsBatch, {
                lesson_ids: ids,
                reason: String(reason || '').trim()
            })
            if (response.data?.success !== false) {
                invalidateGroupLessons()
                const reloads = [...affectedModules]
                    .filter((gmid) => Number.isFinite(gmid) && gmid > 0)
                    .map((gmid) => loadLessons(gmid, true))
                if (reloads.length > 0) {
                    await Promise.all(reloads)
                }
            }
            return response.data
        } catch (error) {
            return {
                success: false,
                message: getApiErrorMessage(error, 'Не удалось отменить занятия.')
            }
        }
    }

    const deleteLesson = async (lessonId, groupModuleId = null) => {
        try {
            const response = await api.delete(apiConfig.deleteLesson(lessonId))
            const gmid = groupModuleId || currentLesson.value?.group_module_id
            if (response.data?.success !== false) {
                invalidateGroupLessons()
                if (gmid) {
                    await loadLessons(gmid, true)
                }
            }
            return response.data
        } catch (error) {
            void error
            return {
                success: false,
                message: error?.response?.data?.message || 'Ошибка сети или сервера.'
            }
        }
    }

    const getLessons = (groupModuleId) => {
        const gmid = Number(groupModuleId)
        return lessonsByGroupModule.value[gmid] || []
    }

    const getGroupLessons = (groupId) => {
        const gid = Number(groupId)
        return lessonsByGroup.value[gid] || []
    }

    const resetLocalState = () => {
        lessonsByGroupModule.value = {}
        lessonsByGroup.value = {}
        currentLesson.value = null
        pendingModuleLoads.clear()
        pendingGroupLoads.clear()
        groupLoadErrors.value = {}
    }

    return {
        lessonsByGroupModule,
        lessonsByGroup,
        currentLesson,
        isLoading,
        groupLoadErrors,
        setCurrentLesson,
        loadLessons,
        loadGroupLessons,
        createLesson,
        updateLesson,
        rescheduleLesson,
        cancelLessons,
        deleteLesson,
        getLessons,
        getGroupLessons,
        invalidateGroupLessons,
        resetLocalState
    }
})
