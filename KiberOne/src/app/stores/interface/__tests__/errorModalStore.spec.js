import { describe, it, expect, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'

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
})
