import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'

export const useLessonsStore = defineStore('lessonsStore', () => {
    const lessonsByGroupModule = ref({})
    const currentLesson = ref(null)
    const isLoading = ref(false)

    const setCurrentLesson = (lesson) => {
        currentLesson.value = lesson
    }

    const loadLessons = async (groupModuleId, force = false) => {
        if (!groupModuleId) return []
        const gmid = Number(groupModuleId)
        if (!force && lessonsByGroupModule.value[gmid]) {
            return lessonsByGroupModule.value[gmid]
        }

        isLoading.value = true
        try {
            const response = await api.get(apiConfig.groupModuleLessons(gmid))
            const data = unwrapApiData(response, response?.data?.data || [])
            const list = Array.isArray(data) ? data : (data && Array.isArray(data.data) ? data.data : [])
            lessonsByGroupModule.value[gmid] = list

            if (list.length > 0 && (!currentLesson.value || currentLesson.value.group_module_id === gmid)) {
                // Default to last or first scheduled lesson
                currentLesson.value = list[list.length - 1]
            }

            return list
        } catch (error) {
            void error
            return []
        } finally {
            isLoading.value = false
        }
    }

    const createLesson = async (groupModuleId, { starts_at, tutor_id = null }) => {
        const gmid = Number(groupModuleId)
        try {
            const response = await api.post(apiConfig.createGroupModuleLesson(gmid), {
                starts_at,
                tutor_id
            })
            if (response.data && (response.data.success !== false)) {
                await loadLessons(gmid, true)
                if (response.data.data?.id || response.data.id) {
                    const createdId = response.data.data?.id || response.data.id
                    const created = lessonsByGroupModule.value[gmid]?.find((l) => l.id === createdId)
                    if (created) {
                        currentLesson.value = created
                    }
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
            if (gmid) {
                await loadLessons(gmid, true)
            }
            return response.data
        } catch (error) {
            void error
            return null
        }
    }

    const deleteLesson = async (lessonId, groupModuleId = null) => {
        try {
            const response = await api.delete(apiConfig.deleteLesson(lessonId))
            const gmid = groupModuleId || currentLesson.value?.group_module_id
            if (gmid) {
                await loadLessons(gmid, true)
            }
            return response.data
        } catch (error) {
            void error
            return { success: false, message: 'Ошибка сети или сервера.' }
        }
    }

    const getLessons = (groupModuleId) => {
        const gmid = Number(groupModuleId)
        return lessonsByGroupModule.value[gmid] || []
    }

    const resetLocalState = () => {
        lessonsByGroupModule.value = {}
        currentLesson.value = null
    }

    return {
        lessonsByGroupModule,
        currentLesson,
        isLoading,
        setCurrentLesson,
        loadLessons,
        createLesson,
        updateLesson,
        deleteLesson,
        getLessons,
        resetLocalState
    }
})
