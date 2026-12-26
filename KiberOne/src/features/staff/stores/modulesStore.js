import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { createDeduplicatedLoader } from '../lib/deduplicateRequest.js'

export const useModulesStore = defineStore('modulesStore', () => {
    const modules = ref([])
    const currentModule = ref(null)

    const setCurrentModule = (module) => {
        currentModule.value = module
    }

    const loadCurrentModule = (moduleId) => {
        currentModule.value = modules.value.find((m) => m.id === moduleId) || null
    }

    const loadModules = createDeduplicatedLoader(modules, async () => {
        const response = await api.get(apiConfig.modules, { suppressErrorModal: true })
        const data = unwrapApiData(response, response?.data?.data || [])
        if (Array.isArray(data)) return data
        if (data && Array.isArray(data.data)) return data.data
        return []
    })

    const addModule = async (moduleData) => {
        try {
            const payload = {
                name: moduleData.name,
                description: moduleData.description || '',
                lessons_count: Number(moduleData.lessons_count || moduleData.less_count || 8)
            }
            const response = await api.post(apiConfig.modules, payload)
            if (response.data && (response.data.success || response.data.id)) {
                await loadModules(true)
            }
            return response.data
        } catch (error) {
            void error
            return null
        }
    }

    const updateModule = async (moduleId, updatedData) => {
        try {
            const payload = {
                name: updatedData.name,
                description: updatedData.description || '',
                lessons_count: Number(updatedData.lessons_count || updatedData.less_count || 8)
            }
            const response = await api.patch(`${apiConfig.modules}/${moduleId}`, payload)
            const result = response.data
            if (result && (result.success || result.id)) {
                await loadModules(true)
            }
            return result
        } catch (error) {
            return {
                success: false,
                message: getApiErrorMessage(error, 'Не удалось обновить модуль.')
            }
        }
    }

    const removeModule = async (moduleId) => {
        try {
            const response = await api.delete(`${apiConfig.modules}/${moduleId}`)
            if (response.data && response.data.success !== false) {
                await loadModules(true)
            }
            return response.data
        } catch (error) {
            return {
                success: false,
                message: getApiErrorMessage(error, 'Не удалось удалить модуль.')
            }
        }
    }

    const resetLocalState = () => {
        modules.value = []
        currentModule.value = null
        loadModules.reset()
    }

    return {
        modules,
        currentModule,
        setCurrentModule,
        loadCurrentModule,
        isLoading: loadModules.loading,
        loadError: loadModules.error,
        loadModules,
        addModule,
        addModules: addModule,
        updateModule,
        updateModules: (data, id) => updateModule(id, data),
        removeModule,
        deleteModules: removeModule,
        resetLocalState
    }
})
