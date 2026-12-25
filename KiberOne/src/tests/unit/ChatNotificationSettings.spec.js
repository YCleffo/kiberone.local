import { afterEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia, disposePinia } from 'pinia'
import { useChatNotificationSettingsStore } from '@/features/chat/stores/chatNotificationSettingsStore.js'

vi.mock('@/shared/stores/interface/toastStore.js', () => ({
    useToastStore: () => ({ addToast: vi.fn() })
}))

let pinia

afterEach(() => {
    if (pinia) disposePinia(pinia)
    pinia = null
    localStorage.removeItem('kiberone.chat.notification.settings.v1')
    vi.useRealTimers()
})

describe('chat notification settings', () => {
    it('does not extend an existing pause and restores the sound mode when it expires', async () => {
        vi.useFakeTimers()
        vi.setSystemTime(new Date('2026-12-22T12:00:00Z'))
        pinia = createPinia()
        setActivePinia(pinia)
        const store = useChatNotificationSettingsStore()
        store.setSoundEnabled(1, true)
        store.muteFor(1, 15 * 60 * 1000)
        const until = store.getSettings(1).mutedUntil

        expect(store.shouldShowNotification(1)).toBe(false)
        expect(store.shouldPlaySound(1)).toBe(false)
        expect(store.shouldShowNotification(2)).toBe(true)
        await vi.advanceTimersByTimeAsync(60 * 1000)
        store.muteFor(1, 60 * 60 * 1000)
        store.disableNotifications(1)
        store.setSoundEnabled(1, false)
        expect(store.getSettings(1).mutedUntil).toBe(until)
        expect(store.getSettings(1).soundEnabled).toBe(true)

        await vi.advanceTimersByTimeAsync(14 * 60 * 1000)
        expect(store.settingsByChatId['1'].mutedUntil).toBeNull()
        expect(store.shouldPlaySound(1)).toBe(true)
        expect(store.getStatusLabel(1)).toBe('Со звуком')
    })

    it('keeps an indefinite pause until notifications are explicitly enabled', () => {
        pinia = createPinia()
        setActivePinia(pinia)
        const store = useChatNotificationSettingsStore()
        store.disableNotifications(2)
        store.muteFor(2, 60 * 1000)
        expect(store.getSettings(2)).toMatchObject({ notificationsEnabled: false, mutedUntil: null })
        expect(store.getStatusLabel(2)).toBe('Отключены')
        store.enableNotifications(2)
        expect(store.shouldShowNotification(2)).toBe(true)
        expect(store.shouldPlaySound(2)).toBe(false)
        expect(store.getStatusLabel(2)).toBe('Без звука')
    })
})
