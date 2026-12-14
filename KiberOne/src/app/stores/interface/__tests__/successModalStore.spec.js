import { describe, it, expect, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'

describe('successModalStore', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
    })

    it('initializes with default state', () => {
        const store = useSuccessModalStore()
        expect(store.isSuccessModalVisible).toBe(false)
        expect(store.successMessage).toBe('')
        expect(store.successMessageTitle).toBe('')
    })

    it('opens success modal and sets message and title', () => {
        const store = useSuccessModalStore()
        store.opensuccessModal('Success', 'Action completed')
        expect(store.isSuccessModalVisible).toBe(true)
        expect(store.successMessageTitle).toBe('Success')
        expect(store.successMessage).toBe('Action completed')
    })

    it('closes success modal and resets state', () => {
        const store = useSuccessModalStore()
        store.opensuccessModal('Success', 'Action completed')
        store.closeSuccessModal()
        expect(store.isSuccessModalVisible).toBe(false)
        expect(store.successMessageTitle).toBe('')
        expect(store.successMessage).toBe('')
    })

    it('does not push history for auto dismiss success toasts', () => {
        const modalStore = useModalStore()
        const store = useSuccessModalStore()

        store.opensuccessModal('Success', 'Action completed')

        expect(modalStore.historyStackCount).toBe(0)
    })

    it('pushes history only once for persistent success dialogs', () => {
        const modalStore = useModalStore()
        const store = useSuccessModalStore()

        store.opensuccessModal('Success', 'First', 0)
        store.opensuccessModal('Success', 'Second', 0)

        expect(modalStore.historyStackCount).toBe(1)
        expect(store.successMessage).toBe('Second')
    })
})
