import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import GlobalToast from '@/shared/ui/feedback/messaging/GlobalToast.vue'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'

describe('GlobalToast', () => {
    let wrapper
    let store
    let preferences

    beforeEach(() => {
        vi.useFakeTimers()
        const pinia = createPinia()
        setActivePinia(pinia)
        store = useToastStore()
        preferences = useUiPreferencesStore()
        wrapper = mount(GlobalToast, {
            global: { plugins: [pinia], stubs: { teleport: true } }
        })
    })

    afterEach(() => {
        wrapper.unmount()
        store.resetStore()
        vi.useRealTimers()
    })

    it('dismisses the toast after the selected duration', async () => {
        preferences.notificationDuration = 2500
        store.addToast({ message: 'Test' })
        await nextTick()
        vi.advanceTimersByTime(2499)
        expect(store.isShowing).toBe(true)
        vi.advanceTimersByTime(1)
        expect(store.isShowing).toBe(false)
    })

    it('leaves notifications visible in manual mode until dismissed', async () => {
        preferences.notificationDuration = 0
        store.addToast({ message: 'Test' })
        await nextTick()
        vi.advanceTimersByTime(10000)
        expect(store.isShowing).toBe(true)
        await wrapper.find('.toast-dismiss').trigger('click')
        expect(store.isShowing).toBe(false)
    })

    it('hides sensitive previews when the preference is turned off', async () => {
        preferences.showNotificationPreviews = true
        store.addToast({ message: 'Private content', hiddenMessage: 'New message' })
        await nextTick()
        expect(wrapper.find('.toast-msg').text()).toBe('Private content')
        preferences.showNotificationPreviews = false
        await nextTick()
        expect(wrapper.find('.toast-msg').text()).toBe('New message')
    })
})
