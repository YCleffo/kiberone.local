import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'

export const useGroupModulesStore = defineStore('groupModulesStore', () => {
    const groupModulesByGroup = ref({})
    const currentGroupModule = ref(null)
    const isLoading = ref(false)

    const setCurrentGroupModule = (groupModule) => {
        currentGroupModule.value = groupModule
    }

    const loadGroupModules = async (groupId, force = false) => {
        if (!groupId) return []
        const gid = Number(groupId)
        if (!force && groupModulesByGroup.value[gid]) {
            return groupModulesByGroup.value[gid]
        }

        isLoading.value = true
        try {
            const response = await api.get(apiConfig.groupModules(gid))
            const data = unwrapApiData(response, response?.data?.data || [])
            const list = Array.isArray(data) ? data : (data && Array.isArray(data.data) ? data.data : [])
            groupModulesByGroup.value[gid] = list

            // Automatically set currentGroupModule if active
            const active = list.find((m) => m.status === 'active') || list[0] || null
            if (!currentGroupModule.value || currentGroupModule.value.group_id === gid) {
                currentGroupModule.value = active
            }

            return list
        } catch (error) {
            void error
            return []
        } finally {
            isLoading.value = false
        }
    }

    const assignModule = async (groupId, { module_id, position = 1 }) => {
        const gid = Number(groupId)
        try {
            const response = await api.post(apiConfig.assignGroupModule(gid), {
                module_id: Number(module_id),
                position: Number(position)
            })
            if (response.data && (response.data.success !== false)) {
                await loadGroupModules(gid, true)
            }
            return response.data
        } catch (error) {
            void error
            return null
        }
    }

    const activateGroupModule = async (groupModuleId, groupId = null) => {
        try {
            const response = await api.post(apiConfig.activateGroupModule(groupModuleId))
            if (response.data && (response.data.success !== false)) {
                const gid = groupId || currentGroupModule.value?.group_id
                if (gid) {
                    await loadGroupModules(gid, true)
                }
            }
            return response.data
        } catch (error) {
            void error
            return null
        }
    }

    const completeGroupModule = async (groupModuleId, groupId = null) => {
        try {
            const response = await api.post(apiConfig.completeGroupModule(groupModuleId))
            if (response.data && (response.data.success !== false)) {
                const gid = groupId || currentGroupModule.value?.group_id
                if (gid) {
                    await loadGroupModules(gid, true)
                }
            }
            return response.data
        } catch (error) {
            void error
            return null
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
    }

    return {
        groupModulesByGroup,
        currentGroupModule,
        isLoading,
        completedModulesByGroup,
        setCurrentGroupModule,
        loadGroupModules,
        assignModule,
        activateGroupModule,
        completeGroupModule,
        getModulesByGroup,
        resetLocalState
    }
})
