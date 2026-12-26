import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'

export const useGroupModulesStore = defineStore('groupModulesStore', () => {
    const groupModulesByGroup = ref({})
    const currentGroupModule = ref(null)
    const isLoading = ref(false)
    const loadErrors = ref({})
    const pendingLoads = new Map()

    const setCurrentGroupModule = (groupModule) => {
        currentGroupModule.value = groupModule
    }

    const pickDefaultModule = (list) =>
        list.find((m) => m.status === 'active') ||
        list.find((m) => m.status === 'planned') ||
        list[0] ||
        null

    const loadGroupModules = async (groupId, force = false) => {
        if (!groupId) return []
        const gid = Number(groupId)
        if (!force && groupModulesByGroup.value[gid]) {
            return groupModulesByGroup.value[gid]
        }
        if (!force && pendingLoads.has(gid)) {
            return pendingLoads.get(gid)
        }

        isLoading.value = true
        delete loadErrors.value[gid]
        const request = (async () => {
            try {
                const response = await api.get(apiConfig.groupModules(gid), { suppressErrorModal: true })
                const data = unwrapApiData(response, response?.data?.data || [])
                const list = Array.isArray(data)
                    ? data
                    : data && Array.isArray(data.data)
                      ? data.data
                      : []
                groupModulesByGroup.value[gid] = list

                if (!currentGroupModule.value || currentGroupModule.value.group_id === gid) {
                    const currentId = currentGroupModule.value?.id
                    currentGroupModule.value =
                        list.find((m) => m.id === currentId) || pickDefaultModule(list)
                }

                return list
            } catch (error) {
                loadErrors.value[gid] = error
                return []
            } finally {
                isLoading.value = false
                pendingLoads.delete(gid)
            }
        })()

        pendingLoads.set(gid, request)
        return request
    }

    const assignModule = async (groupId, { module_id, position = 1 }) => {
        const gid = Number(groupId)
        try {
            const response = await api.post(apiConfig.assignGroupModule(gid), {
                module_id: Number(module_id),
                position: Number(position)
            })
            if (response.data && response.data.success !== false) {
                await loadGroupModules(gid, true)
            }
            return response.data
        } catch (error) {
            void error
            return error?.response?.data || null
        }
    }

    const activateGroupModule = async (groupModuleId, groupId = null) => {
        try {
            const response = await api.post(apiConfig.activateGroupModule(groupModuleId))
            if (response.data && response.data.success !== false) {
                const gid = groupId || currentGroupModule.value?.group_id
                if (gid) {
                    await loadGroupModules(gid, true)
                }
            }
            return response.data
        } catch (error) {
            void error
            return error?.response?.data || null
        }
    }

    const completeGroupModule = async (groupModuleId, groupId = null) => {
        try {
            const response = await api.post(apiConfig.completeGroupModule(groupModuleId))
            if (response.data && response.data.success !== false) {
                const gid = groupId || currentGroupModule.value?.group_id
                if (gid) {
                    await loadGroupModules(gid, true)
                }
            }
            return response.data
        } catch (error) {
            void error
            return error?.response?.data || null
        }
    }

    const deleteGroupModule = async (groupModuleId, groupId = null) => {
        try {
            const response = await api.delete(apiConfig.deleteGroupModule(groupModuleId))
            const data = response?.data
            if (data && data.success !== false) {
                const gid = groupId || currentGroupModule.value?.group_id
                if (gid) {
                    await loadGroupModules(Number(gid), true)
                }
                if (Number(currentGroupModule.value?.id) === Number(groupModuleId)) {
                    currentGroupModule.value = null
                }
            }
            return data
        } catch (error) {
            return error?.response?.data || {
                success: false,
                message: error?.message || 'Не удалось удалить модуль группы.'
            }
        }
    }

    const getModulesByGroup = (groupId) => {
        const gid = Number(groupId)
        return groupModulesByGroup.value[gid] || []
    }

    const completedModulesByGroup = computed(() => {
        const counts = {}
        Object.entries(groupModulesByGroup.value).forEach(([gid, modules]) => {
            counts[gid] = modules.filter((m) => m.status === 'completed').length
        })
        return counts
    })

    const resetLocalState = () => {
        groupModulesByGroup.value = {}
        currentGroupModule.value = null
        pendingLoads.clear()
        loadErrors.value = {}
    }

    return {
        groupModulesByGroup,
        currentGroupModule,
        isLoading,
        loadErrors,
        completedModulesByGroup,
        pickDefaultModule,
        setCurrentGroupModule,
        loadGroupModules,
        assignModule,
        activateGroupModule,
        completeGroupModule,
        deleteGroupModule,
        getModulesByGroup,
        resetLocalState
    }
})
