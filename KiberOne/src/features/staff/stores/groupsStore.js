import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import {
    getApiErrorMessage,
    isSuccessfulResponse,
    unwrapApiData
} from '@/shared/lib/http/apiHelpers.js'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import apiConfig from '@/apiConfig'
import { createDeduplicatedLoader } from '../lib/deduplicateRequest.js'
import { useStudentDirectoryStore } from './studentDirectoryStore.js'

const DAY_PRIORITY = Object.freeze({
    пн: 1,
    вт: 2,
    ср: 3,
    чт: 4,
    пт: 5,
    сб: 6,
    вс: 7
})

const sortGroups = (list = []) => {
    return [...list].sort((a, b) => {
        const dayA = DAY_PRIORITY[a.day?.toString().toLowerCase().trim()] || 99
        const dayB = DAY_PRIORITY[b.day?.toString().toLowerCase().trim()] || 99

        if (dayA !== dayB) {
            return dayA - dayB
        }

        const timeA = a.time || ''
        const timeB = b.time || ''
        return timeA.localeCompare(timeB)
    })
}

export const useGroupsStore = defineStore('groupsStore', () => {
    const groups = ref([])
    const currentGroup = ref(null)
    const userGroup = ref(null)

    const loadGroups = createDeduplicatedLoader(groups, async () => {
        const response = await api.get(apiConfig.groups, { suppressErrorModal: true })
        const payload = unwrapApiData(response, [])
        const rawGroups = Array.isArray(payload)
            ? payload
            : payload && Array.isArray(payload.data)
              ? payload.data
              : []
        return sortGroups(rawGroups)
    })

    const getGroupById = (groupId) => {
        return groups.value.find((group) => Number(group.id) === Number(groupId)) || null
    }

    const setCurrentGroup = (group) => {
        currentGroup.value = group
    }

    const reloadGroupDirectories = async () => {
        try {
            await Promise.all([loadGroups(true), useStudentDirectoryStore().loadStudents(true)])
        } catch (error) {
            schoolConsole.warn('Не удалось обновить список групп и учеников', error)
        }
    }

    const saveGroup = async (groupData, id = null) => {
        try {
            const response =
                id === null
                    ? await api.post(apiConfig.addGroup, groupData)
                    : await api.patch(apiConfig.updateGroup(id), groupData)
            const data = unwrapApiData(response)
            if (!isSuccessfulResponse(response) || !data?.group_id) {
                return {
                    success: false,
                    message: getApiErrorMessage(response, 'Не удалось сохранить группу.')
                }
            }
            await reloadGroupDirectories()
            return { success: true, groupId: data.group_id }
        } catch (error) {
            return {
                success: false,
                message: getApiErrorMessage(error, 'Не удалось сохранить группу.')
            }
        }
    }

    const addGroup = (groupData) => saveGroup(groupData)
    const updateGroup = (id, groupData) => saveGroup(groupData, id)

    const removeGroup = async (groupId) => {
        try {
            const response = await api.delete(apiConfig.delGroup(groupId))
            if (isSuccessfulResponse(response)) {
                if (Number(currentGroup.value?.id) === Number(groupId)) currentGroup.value = null
                await reloadGroupDirectories()
            }
            return response.data
        } catch (error) {
            return {
                success: false,
                message: getApiErrorMessage(error, 'Не удалось удалить группу.')
            }
        }
    }

    const resetLocalState = () => {
        groups.value = []
        currentGroup.value = null
        userGroup.value = null
        loadGroups.reset()
    }

    return {
        groups,
        currentGroup,
        userGroup,
        isLoading: loadGroups.loading,
        loadError: loadGroups.error,
        loadGroups,
        getGroupById,
        setCurrentGroup,
        addGroup,
        updateGroup,
        removeGroup,
        resetLocalState
    }
})
