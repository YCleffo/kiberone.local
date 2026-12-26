import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { unwrapApiData, getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'

const defaults = Object.freeze({
    allow_messages: true,
    allow_calls: true,
    show_online_status: true
})

export const usePrivacySettingsStore = defineStore('privacy-settings', () => {
    const settings = ref({ ...defaults })
    const isLoading = ref(false)
    const savingKey = ref(null)
    const isLoaded = ref(false)

    const load = async ({ force = false } = {}) => {
        if ((isLoaded.value && !force) || isLoading.value) return settings.value
        isLoading.value = true
        try {
            const response = await api.get(apiConfig.privacySettings, {
                params: { scope: 'privacy' },
                withStudentContext: true
            })
            const payload = unwrapApiData(response)
            settings.value = { ...defaults, ...(payload.settings || {}) }
            isLoaded.value = true
            return settings.value
        } finally {
            isLoading.value = false
        }
    }

    const update = async (key, value) => {
        if (!Object.hasOwn(defaults, key) || savingKey.value) return false
        const previous = settings.value[key]
        settings.value = { ...settings.value, [key]: Boolean(value) }
        savingKey.value = key
        try {
            const response = await api.post(
                apiConfig.privacySettings,
                { scope: 'privacy', settings: settings.value },
                { withStudentContext: true }
            )
            const payload = unwrapApiData(response)
            settings.value = { ...defaults, ...(payload.settings || settings.value) }
            isLoaded.value = true
            useToastStore().addToast({ message: 'Настройки конфиденциальности сохранены', groupKey: 'privacy-settings' })
            return true
        } catch (error) {
            settings.value = { ...settings.value, [key]: previous }
            useErrorModalStore().openErrorModal(
                'Настройки не сохранены',
                'Не удалось изменить конфиденциальность',
                getApiErrorMessage(error, 'Повторите попытку.')
            )
            return false
        } finally {
            savingKey.value = null
        }
    }

    const reset = () => {
        settings.value = { ...defaults }
        isLoaded.value = false
        savingKey.value = null
    }

    return { settings, isLoading, savingKey, isLoaded, load, update, reset }
})
