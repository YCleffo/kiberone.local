import { beforeEach, describe, expect, it } from 'vitest'
import {
    areSystemSoundsEnabled,
    migrateNotificationSoundDefaults
} from '@/features/settings/lib/systemAudio.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { createStorageMock, setupTestPinia } from '@/tests/helpers'

describe('systemAudio notification sound defaults', () => {
    beforeEach(() => {
        setupTestPinia()
        Object.defineProperty(globalThis, 'localStorage', {
            value: createStorageMock(),
            configurable: true
        })
        localStorage.clear()
        delete window._appSystemSoundsEnabled
        delete window._appAudioContext
    })

    it('resets legacy stored sound preferences to false once', () => {
        localStorage.setItem('isNotificationSoundEnabled', 'true')
        localStorage.setItem('isHapticAudioEnabled', 'true')

        expect(migrateNotificationSoundDefaults()).toBe(true)
        expect(localStorage.getItem('isNotificationSoundEnabled')).toBe('false')
        expect(localStorage.getItem('isHapticAudioEnabled')).toBe('false')
        expect(localStorage.getItem('notificationSoundDefaultsVersion')).toBe('2')
    })

    it('does not override user choices after the migration has run', () => {
        localStorage.setItem('notificationSoundDefaultsVersion', '2')
        localStorage.setItem('isNotificationSoundEnabled', 'true')
        localStorage.setItem('isHapticAudioEnabled', 'true')

        expect(migrateNotificationSoundDefaults()).toBe(false)
        expect(localStorage.getItem('isNotificationSoundEnabled')).toBe('true')
        expect(localStorage.getItem('isHapticAudioEnabled')).toBe('true')
    })

    it('keeps stored legacy true sound disabled at runtime', () => {
        localStorage.setItem('isNotificationSoundEnabled', 'true')

        expect(areSystemSoundsEnabled()).toBe(false)
        expect(localStorage.getItem('notificationSoundDefaultsVersion')).toBe('2')
    })

    it('forces modalStore sound settings off when loading legacy local state', () => {
        localStorage.setItem('isNotificationSoundEnabled', 'true')
        localStorage.setItem('isHapticAudioEnabled', 'true')

        const store = useModalStore()
        store.loadStateFromLocalStorage()

        expect(store.isNotificationSoundEnabled).toBe(false)
        expect(store.isHapticAudioEnabled).toBe(false)
        expect(window._appSystemSoundsEnabled).toBe(false)
        expect(localStorage.getItem('notificationSoundDefaultsVersion')).toBe('2')
    })

    it('allows toggling sound back on and persists it after migration', () => {
        const store = useModalStore()
        store.loadStateFromLocalStorage()
        store.setAndPersistSetting('isNotificationSoundEnabled', true, { sync: false })

        expect(localStorage.getItem('isNotificationSoundEnabled')).toBe('true')
        expect(localStorage.getItem('notificationSoundDefaultsVersion')).toBe('2')

        setupTestPinia()
        const reloaded = useModalStore()
        reloaded.loadStateFromLocalStorage()

        expect(reloaded.isNotificationSoundEnabled).toBe(true)
    })
})
