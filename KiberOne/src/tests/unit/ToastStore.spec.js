import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'

describe('toastStore', () => {
    beforeEach(() => {
        vi.useFakeTimers()
        setActivePinia(createPinia())
    })

    it('rejects an empty notification payload', () => {
        const store = useToastStore()

        expect(store.addToast(null)).toBe(false)
        expect(store.addToast({ message: '   ' })).toBe(false)
        expect(store.currentToast).toBeNull()
    })

    it('does not let the closing timer hide the next notification', () => {
        const store = useToastStore()
        store.addToast({ message: 'Первое' })
        store.closeCurrent()
        store.addToast({ message: 'Второе' })

        expect(store.currentToast.message).toBe('Первое')
        expect(store.queue).toHaveLength(1)

        vi.advanceTimersByTime(300)

        expect(store.isShowing).toBe(true)
        expect(store.currentToast.message).toBe('Второе')
        expect(store.queue).toHaveLength(0)
    })

    it('groups repeated notifications in the active toast', () => {
        const store = useToastStore()
        const toast = {
            groupKey: 'network',
            message: 'Нет соединения',
            formatMessage: (count) => `Нет соединения (${count})`
        }

        store.addToast(toast)
        store.addToast(toast)

        expect(store.currentToast.count).toBe(2)
        expect(store.currentToast.message).toBe('Нет соединения (2)')
    })

    it('shows a new grouped notification received while the previous one is closing', () => {
        const store = useToastStore()
        store.addToast({ groupKey: 'settings', message: 'Настройки сохранены' })
        store.closeCurrent()
        store.addToast({ groupKey: 'settings', message: 'Настройки сохранены' })
        vi.advanceTimersByTime(300)
        expect(store.isShowing).toBe(true)
        expect(store.currentToast.groupKey).toBe('settings')
        expect(store.currentToast.count).toBe(1)
    })
})
