import { defineStore } from 'pinia'
import { onScopeDispose, ref, watch } from 'vue'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'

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

const normalizeSettings = (raw) => {
    const data = raw && typeof raw === 'object' ? raw : {}
    const mutedUntil = Number(data.mutedUntil)
    return {
        notificationsEnabled: data.notificationsEnabled !== false,
        soundEnabled: data.soundEnabled === true,
        mutedUntil: data.notificationsEnabled !== false && Number.isFinite(mutedUntil) && mutedUntil > 0
            ? mutedUntil
            : null,
        updatedAt: data.updatedAt || null
    }
}

const formatMutedUntil = (timestamp) => {
    const value = Number(timestamp || 0)
    if (!value) return ''

    const date = new Date(value)
    if (Number.isNaN(date.getTime())) return ''

    const today = new Date()
    const tomorrow = new Date()
    tomorrow.setDate(today.getDate() + 1)

    const time = date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
    if (date.toDateString() === today.toDateString()) return `До ${time}`
    if (date.toDateString() === tomorrow.toDateString()) return `До завтра, ${time}`

    return `До ${date.toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit', year: '2-digit' })}, ${time}`
}

export const useChatNotificationSettingsStore = defineStore('chatNotificationSettingsStore', () => {
    const settingsByChatId = ref(readStorage())
    let expiryTimer = null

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
            message: saved ? 'Сохранено' : 'Не удалось сохранить уведомления',
            groupKey: 'chat-notification-settings'
        })
    }

    const scheduleExpiry = () => {
        clearTimeout(expiryTimer)
        const now = safeNow()
        const next = { ...settingsByChatId.value }
        let changed = false
        let nearest = Infinity
        for (const [key, raw] of Object.entries(next)) {
            const settings = normalizeSettings(raw)
            if (!settings.mutedUntil) continue
            if (settings.mutedUntil <= now) {
                next[key] = { ...settings, mutedUntil: null }
                changed = true
            } else {
                nearest = Math.min(nearest, settings.mutedUntil)
            }
        }
        if (changed) {
            settingsByChatId.value = next
            save()
        } else if (Number.isFinite(nearest)) {
            expiryTimer = setTimeout(scheduleExpiry, Math.min(nearest - now, 2147483647))
        }
    }

    watch(settingsByChatId, scheduleExpiry, { immediate: true, flush: 'sync' })
    onScopeDispose(() => clearTimeout(expiryTimer))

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

    const disableNotifications = (chatId) => {
        if (isChatMuted(chatId)) return getSettings(chatId)
        return setSettings(chatId, {
            notificationsEnabled: false,
            mutedUntil: null
        })
    }

    const setSoundEnabled = (chatId, enabled) => {
        if (isChatMuted(chatId)) return getSettings(chatId)
        return setSettings(chatId, {
            soundEnabled: Boolean(enabled)
        })
    }

    const muteFor = (chatId, durationMs) => {
        const duration = Number(durationMs || 0)
        if (!Number.isFinite(duration) || duration <= 0 || isChatMuted(chatId)) {
            return getSettings(chatId)
        }

        return setSettings(chatId, {
            notificationsEnabled: true,
            mutedUntil: safeNow() + duration
        })
    }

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
        if (!settings.notificationsEnabled) return 'Отключены'
        if (settings.mutedUntil && settings.mutedUntil > safeNow()) {
            return formatMutedUntil(settings.mutedUntil)
        }
        return settings.soundEnabled ? 'Со звуком' : 'Без звука'
    }

    return {
        settingsByChatId,
        getSettings,
        enableNotifications,
        disableNotifications,
        setSoundEnabled,
        muteFor,
        isChatMuted,
        shouldShowNotification,
        shouldPlaySound,
        getStatusLabel
    }
})
