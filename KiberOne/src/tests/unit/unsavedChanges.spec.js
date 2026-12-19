import { afterEach, describe, expect, it } from 'vitest'
import {
    confirmDiscardUnsavedChanges,
    hasUnsavedChanges,
    registerUnsavedChanges
} from '@/shared/lib/unsavedChanges.js'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'

describe('unsavedChanges registry', () => {
    const registrations = []
    const register = (...args) => {
        const unregister = registerUnsavedChanges(...args)
        registrations.push(unregister)
        return unregister
    }
    afterEach(() => {
        registrations.splice(0).forEach((unregister) => unregister())
        useConfirm().resetConfirmQueue()
    })

    it('tracks dirty entries and unregisters them', () => {
        let dirty = false
        const unregister = register(() => dirty)
        expect(hasUnsavedChanges()).toBe(false)
        dirty = true
        expect(hasUnsavedChanges()).toBe(true)
        unregister()
        expect(hasUnsavedChanges()).toBe(false)
    })

    it('ignores clean entries and broken getters', () => {
        register(() => false)
        register(() => {
            throw new Error('broken')
        })
        expect(hasUnsavedChanges()).toBe(false)
    })

    it('shows one sensible dialog and resolves true on confirm', async () => {
        register(() => true)
        const confirm = useConfirm()

        const pending = confirmDiscardUnsavedChanges()
        expect(confirm.state.isOpen).toBe(true)
        expect(confirm.state.title).toBe('Несохранённые изменения')
        expect(confirm.state.confirmText).toBe('Выйти')
        expect(confirm.state.cancelText).toBe('Остаться')
        expect(confirm.state.queueCount).toBe(0)

        const duplicate = confirmDiscardUnsavedChanges()
        await expect(duplicate).resolves.toBe(false)
        expect(confirm.state.queueCount).toBe(0)

        await confirm.handleConfirm()
        await expect(pending).resolves.toBe(true)
        expect(confirm.state.isOpen).toBe(false)
    })

    it('keeps unsaved data when the dialog is cancelled', async () => {
        register(() => true)
        const confirm = useConfirm()

        const pending = confirmDiscardUnsavedChanges()
        confirm.handleCancel()

        await expect(pending).resolves.toBe(false)
        expect(hasUnsavedChanges()).toBe(true)
        expect(confirm.state.isOpen).toBe(false)
    })
})
