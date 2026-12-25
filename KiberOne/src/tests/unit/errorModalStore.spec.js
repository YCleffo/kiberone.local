import { describe, it, expect, beforeEach, vi } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'

describe('errorModalStore', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
    })

    it('initializes with default state', () => {
        const store = useErrorModalStore()
        expect(store.isErrorModalVisible).toBe(false)
        expect(store.errorMessage).toBe('')
    })

    it('opens error modal and sets message', () => {
        const store = useErrorModalStore()
        store.openErrorModal('Test error message')
        expect(store.isErrorModalVisible).toBe(true)
        expect(store.errorMessage).toBe('Test error message')
    })

    it('closes error modal and resets message', () => {
        const store = useErrorModalStore()
        store.openErrorModal('Test error message')
        store.closeErrorModal()
        expect(store.isErrorModalVisible).toBe(false)
        expect(store.errorMessage).toBe('')
    })

    it('does not push duplicate history entries while the error modal is already visible', () => {
        const modalStore = useModalStore()
        const store = useErrorModalStore()

        store.openErrorModal('First error')
        store.openErrorModal('Second error')

        expect(modalStore.historyStackCount).toBe(1)
        expect(store.errorMessage).toBe('Second error')
    })

    it('closes the visible error on browser back without consuming another history entry', () => {
        const modal = useModalStore()
        const error = useErrorModalStore()
        modal.teardownHistory()
        const back = vi.spyOn(window.history, 'back').mockImplementation(() => {})
        try {
            error.openErrorModal('Error', 0)
            expect(modal.historyStackCount).toBe(1)
            window.dispatchEvent(new PopStateEvent('popstate'))
            expect(error.isErrorModalVisible).toBe(false)
            expect(modal.historyStackCount).toBe(0)
            expect(back).not.toHaveBeenCalled()
        } finally {
            modal.teardownHistory()
            back.mockRestore()
        }
    })
})
