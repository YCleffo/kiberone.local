import { defineStore } from 'pinia'
import { ref } from 'vue'
import { useToastStore } from '@/app/stores/interface/toastStore.js'

const STORAGE_KEY = 'kiberone.chat.notification.settings.v1'

const DEFAULT_SETTINGS = Object.freeze({
    notificationsEnabled: true,
    soundEnabled: false,
    mutedUntil: null,
    updatedAt: null
})

const toChatKey = (chatId) => {
    const normalized = String(chatId || '').trim()
    return normalized || null
}

const safeNow = () => Date.now()

const readStorage = () => {
    if (typeof window === 'undefined') return {}

    try {
        const raw = window.localStorage.getItem(STORAGE_KEY)
        if (!raw) return {}
        const parsed = JSON.parse(raw)
        return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {}
    } catch {
        return {}
    }
}

const normalizeSettings = (raw = {}) => ({
    notificationsEnabled: raw.notificationsEnabled !== false,
    soundEnabled: raw.soundEnabled === true,
    mutedUntil: Number(raw.mutedUntil || 0) > 0 ? Number(raw.mutedUntil) : null,
    updatedAt: raw.updatedAt || null
})

const formatMutedUntil = (timestamp) => {
    const value = Number(timestamp || 0)
    if (!value) return ''

    const date = new Date(value)
    if (Number.isNaN(date.getTime())) return ''

    const today = new Date()
    const tomorrow = new Date()
    tomorrow.setDate(today.getDate() + 1)

    const time = date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
    if (date.toDateString() === today.toDateString()) return `до ${time}`
    if (date.toDateString() === tomorrow.toDateString()) return `до завтра, ${time}`

    return `до ${date.toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit', year: '2-digit' })}, ${time}`
}

export const useChatNotificationSettingsStore = defineStore('chatNotificationSettingsStore', () => {
    const settingsByChatId = ref(readStorage())

    const save = () => {
        if (typeof window === 'undefined') return false
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(settingsByChatId.value))
            return true
        } catch {
            return false
        }
    }

    const notifySaved = () => {
        const saved = save()
        useToastStore().addToast({
            message: saved ? 'Настройки чата сохранены' : 'Не удалось сохранить настройки чата в браузере',
            groupKey: 'chat-notification-settings'
        })
    }

    const getSettings = (chatId) => {
        const key = toChatKey(chatId)
        if (!key) return { ...DEFAULT_SETTINGS }

        const normalized = normalizeSettings(settingsByChatId.value[key])
        if (normalized.mutedUntil && normalized.mutedUntil <= safeNow()) {
            normalized.mutedUntil = null
            settingsByChatId.value = {
                ...settingsByChatId.value,
                [key]: normalized
            }
            save()
        }

        return normalized
    }

    const setSettings = (chatId, patch = {}) => {
        const key = toChatKey(chatId)
        if (!key) return getSettings(chatId)

        const next = {
            ...getSettings(key),
            ...patch,
            updatedAt: new Date().toISOString()
        }

        settingsByChatId.value = {
            ...settingsByChatId.value,
            [key]: normalizeSettings(next)
        }
        notifySaved()
        return getSettings(key)
    }

    const enableNotifications = (chatId) =>
        setSettings(chatId, {
            notificationsEnabled: true,
            mutedUntil: null
        })

    const disableNotifications = (chatId) =>
        setSettings(chatId, {
            notificationsEnabled: false,
            mutedUntil: null
        })

    const setSoundEnabled = (chatId, enabled) =>
        setSettings(chatId, {
            soundEnabled: Boolean(enabled)
        })

    const muteFor = (chatId, durationMs) => {
        const duration = Number(durationMs || 0)
        if (duration <= 0) return enableNotifications(chatId)

        return setSettings(chatId, {
            notificationsEnabled: true,
            mutedUntil: safeNow() + duration
        })
    }

    const clearMute = (chatId) => setSettings(chatId, { mutedUntil: null })

    const isChatMuted = (chatId) => {
        const settings = getSettings(chatId)
        if (!settings.notificationsEnabled) return true
        return Boolean(settings.mutedUntil && settings.mutedUntil > safeNow())
    }

    const shouldShowNotification = (chatId) => !isChatMuted(chatId)

    const shouldPlaySound = (chatId) => {
        const settings = getSettings(chatId)
        return shouldShowNotification(chatId) && settings.soundEnabled
    }

    const getStatusLabel = (chatId) => {
        const settings = getSettings(chatId)
        if (!settings.notificationsEnabled) return 'Уведомления отключены'
        if (settings.mutedUntil && settings.mutedUntil > safeNow()) {
            return `Без уведомлений ${formatMutedUntil(settings.mutedUntil)}`
        }
        return settings.soundEnabled ? 'Уведомления со звуком' : 'Уведомления без звука'
    }

    const resetChatSettings = (chatId) => {
        const key = toChatKey(chatId)
        if (!key) return
        const next = { ...settingsByChatId.value }
        delete next[key]
        settingsByChatId.value = next
        notifySaved()
    }

    return {
        settingsByChatId,
        getSettings,
        setSettings,
        enableNotifications,
        disableNotifications,
        setSoundEnabled,
        muteFor,
        clearMute,
        isChatMuted,
        shouldShowNotification,
        shouldPlaySound,
        getStatusLabel,
        resetChatSettings
    }
})
