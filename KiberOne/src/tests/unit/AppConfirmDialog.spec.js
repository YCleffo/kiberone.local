import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount } from '@vue/test-utils'
import AppConfirmDialog from '@/shared/ui/feedback/dialogs/AppConfirmDialog.vue'
import AppFormActions from '@/shared/ui/actions/AppFormActions.vue'
import { useConfirm, confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { setActivePinia, createPinia } from 'pinia'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'

describe('AppConfirmDialog.vue', () => {
    let attachTarget

    beforeEach(() => {
        setActivePinia(createPinia())
        attachTarget = document.createElement('div')
        document.body.appendChild(attachTarget)
    })

    afterEach(() => {
        useConfirm().resetConfirmQueue()
        if (attachTarget && attachTarget.parentNode) {
            attachTarget.parentNode.removeChild(attachTarget)
        }
        document.body.innerHTML = ''
    })

    it('renders title and message when open', async () => {
        const wrapper = mount(AppConfirmDialog, {
            props: {
                modelValue: true,
                title: 'Удалить запись?',
                message: 'Это действие необратимо.'
            },
            attachTo: attachTarget
        })

        expect(document.body.textContent).toContain('Удалить запись?')
        expect(document.body.textContent).toContain('Это действие необратимо.')
        wrapper.unmount()
    })

    it('does not render card when modelValue is false', () => {
        const wrapper = mount(AppConfirmDialog, {
            props: {
                modelValue: false,
                title: 'Удалить запись?'
            },
            attachTo: attachTarget
        })

        expect(document.querySelector('.app-confirm-dialog__card')).toBeNull()
        wrapper.unmount()
    })

    it('defaults confirmText to "Удалить" for danger and "Подтвердить" for others', () => {
        const dangerWrapper = mount(AppConfirmDialog, {
            props: {
                modelValue: true,
                variant: 'danger'
            },
            attachTo: attachTarget
        })
        const confirmBtn = document.querySelector('.app-confirm-dialog__btn-confirm')
        expect(confirmBtn.textContent).toContain('Удалить')
        dangerWrapper.unmount()

        const primaryWrapper = mount(AppConfirmDialog, {
            props: {
                modelValue: true,
                variant: 'primary'
            },
            attachTo: attachTarget
        })
        const primaryConfirmBtn = document.querySelector('.app-confirm-dialog__btn-confirm')
        expect(primaryConfirmBtn.textContent).toContain('Подтвердить')
        primaryWrapper.unmount()
    })

    it('emits confirm and update:modelValue(false) on confirm button click', async () => {
        const wrapper = mount(AppConfirmDialog, {
            props: {
                modelValue: true,
                title: 'Тест'
            },
            attachTo: attachTarget
        })

        const confirmBtn = document.querySelector('.app-confirm-dialog__btn-confirm')
        expect(confirmBtn).not.toBeNull()
        confirmBtn.click()

        expect(wrapper.emitted('confirm')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')[0]).toEqual([false])
        wrapper.unmount()
    })

    it('emits cancel and update:modelValue(false) on cancel button click', async () => {
        const wrapper = mount(AppConfirmDialog, {
            props: {
                modelValue: true,
                title: 'Тест'
            },
            attachTo: attachTarget
        })

        const cancelBtn = document.querySelector('.app-confirm-dialog__btn-cancel')
        expect(cancelBtn).not.toBeNull()
        cancelBtn.click()

        expect(wrapper.emitted('cancel')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')[0]).toEqual([false])
        wrapper.unmount()
    })

    it('closes on backdrop click when closeOnBackdrop is true', async () => {
        const wrapper = mount(AppConfirmDialog, {
            props: {
                modelValue: true,
                closeOnBackdrop: true
            },
            attachTo: attachTarget
        })

        const backdrop = document.querySelector('.app-confirm-dialog__backdrop')
        backdrop.click()

        expect(wrapper.emitted('cancel')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        wrapper.unmount()
    })

    it('does not close on backdrop click when closeOnBackdrop is false', async () => {
        const wrapper = mount(AppConfirmDialog, {
            props: {
                modelValue: true,
                closeOnBackdrop: false
            },
            attachTo: attachTarget
        })

        const backdrop = document.querySelector('.app-confirm-dialog__backdrop')
        backdrop.click()

        expect(wrapper.emitted('cancel')).toBeFalsy()
        wrapper.unmount()
    })

    it('closes on Escape key press', async () => {
        const wrapper = mount(AppConfirmDialog, {
            props: {
                modelValue: true,
                closeOnEsc: true
            },
            attachTo: attachTarget
        })

        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))

        expect(wrapper.emitted('cancel')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        wrapper.unmount()
    })

    it('handles async onConfirm callback and manages loading state', async () => {
        let resolveAsync
        const asyncAction = vi.fn(
            () =>
                new Promise((resolve) => {
                    resolveAsync = resolve
                })
        )

        const wrapper = mount(AppConfirmDialog, {
            props: {
                modelValue: true,
                onConfirm: asyncAction
            },
            attachTo: attachTarget
        })

        const confirmBtn = document.querySelector('.app-confirm-dialog__btn-confirm')
        confirmBtn.click()
        await wrapper.vm.$nextTick()

        expect(asyncAction).toHaveBeenCalled()
        // While running, cancel button is disabled
        const cancelBtn = document.querySelector('.app-confirm-dialog__btn-cancel')
        expect(cancelBtn.disabled).toBe(true)

        resolveAsync(true)
        await Promise.resolve()
        await wrapper.vm.$nextTick()

        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('close')).toBeTruthy()
        wrapper.unmount()
    })

    it('integrates with AppFormActions when confirmDelete is true', async () => {
        const wrapper = mount(AppFormActions, {
            props: {
                deleteText: 'Удалить',
                confirmDelete: true,
                confirmTitle: 'Точно удалить запись?'
            },
            attachTo: attachTarget
        })

        // Find the initial delete button
        const deleteButton = wrapper.findAll('button').find((b) => b.text().includes('Удалить'))
        expect(deleteButton).toBeDefined()

        // Clicking delete opens the confirm dialog without emitting delete yet
        await deleteButton.trigger('click')
        expect(wrapper.emitted('delete')).toBeFalsy()
        expect(document.body.textContent).toContain('Точно удалить запись?')

        // Confirming in the dialog triggers delete emission
        const confirmBtn = document.querySelector('.app-confirm-dialog__btn-confirm')
        expect(confirmBtn).not.toBeNull()
        confirmBtn.click()
        await wrapper.vm.$nextTick()

        expect(wrapper.emitted('delete')).toBeTruthy()
        wrapper.unmount()
    })

    it('uses a neutral default for generic confirmations', async () => {
        const confirm = useConfirm()
        const pending = confirm({ message: 'Продолжить?' })
        expect(confirm.state.variant).toBe('info')
        expect(confirm.state.confirmText).toBe('Подтвердить')
        confirm.handleCancel()
        expect(await pending).toBe(false)
        const wrapper = mount(AppConfirmDialog, { props: { modelValue: true }, attachTo: attachTarget })
        expect(document.querySelector('.app-confirm-dialog__card--info')).not.toBeNull()
        expect(document.querySelector('.app-confirm-dialog__btn-confirm').textContent).toContain('Подтвердить')
        wrapper.unmount()
    })

    it('provides useConfirm programmatic helper', async () => {
        const confirm = useConfirm()

        const promise = confirm({
            title: 'Программный вызов',
            message: 'Подтвердите действие',
            variant: 'warning'
        })

        expect(confirm.state.isOpen).toBe(true)
        expect(confirm.state.title).toBe('Программный вызов')
        expect(confirm.state.variant).toBe('warning')

        confirm.handleConfirm()
        const result = await promise
        expect(result).toBe(true)
        expect(confirm.state.isOpen).toBe(false)
    })

    describe('confirmAction API', () => {
        it('executes action and resolves with result when confirmed', async () => {
            const confirm = useConfirm()
            const mockAction = vi.fn().mockResolvedValue({ success: true, id: 42 })

            const promise = confirmAction({
                title: 'Удалить запись',
                message: 'Вы уверены?',
                action: mockAction
            })

            expect(confirm.state.isOpen).toBe(true)
            expect(confirm.state.title).toBe('Удалить запись')
            expect(confirm.state.message).toBe('Вы уверены?')
            expect(mockAction).not.toHaveBeenCalled()

            await confirm.handleConfirm()
            const result = await promise

            expect(mockAction).toHaveBeenCalledTimes(1)
            expect(result).toEqual({ success: true, id: 42 })
            expect(confirm.state.isOpen).toBe(false)
            expect(confirm.state.loading).toBe(false)
        })

        it('does not execute action and resolves with false when cancelled', async () => {
            const confirm = useConfirm()
            const mockAction = vi.fn().mockResolvedValue(true)

            const promise = confirmAction({
                message: 'Удалить?',
                action: mockAction
            })

            expect(confirm.state.isOpen).toBe(true)

            confirm.handleCancel()
            const result = await promise

            expect(mockAction).not.toHaveBeenCalled()
            expect(result).toBe(false)
            expect(confirm.state.isOpen).toBe(false)
        })

        it('triggers toast with successMessage string or function', async () => {
            const confirm = useConfirm()
            const toastStore = useToastStore()
            const addSpy = vi.spyOn(toastStore, 'addToast')

            const promise = confirmAction({
                message: 'Удалить ученика?',
                action: async () => ({ name: 'Иван' }),
                successMessage: (res) => `Ученик ${res.name} удален`
            })

            await confirm.handleConfirm()
            const result = await promise

            expect(result).toEqual({ name: 'Иван' })
            expect(addSpy).toHaveBeenCalledWith({ message: 'Ученик Иван удален' })
        })

        it('resets loading and isOpen and rejects when action throws an error', async () => {
            const confirm = useConfirm()
            const failingAction = vi.fn().mockRejectedValue(new Error('Network error'))

            const promise = confirmAction({
                message: 'Попробовать снова?',
                action: failingAction
            })

            expect(confirm.state.isOpen).toBe(true)

            const confirmPromise = confirm.handleConfirm()
            await expect(promise).rejects.toThrow('Network error')
            await confirmPromise

            expect(confirm.state.isOpen).toBe(false)
            expect(confirm.state.loading).toBe(false)
        })

        it('falls back to boolean confirmation when no action is passed', async () => {
            const confirm = useConfirm()

            const promise = confirmAction({
                message: 'Просто подтверждение?'
            })

            expect(confirm.state.isOpen).toBe(true)
            confirm.handleConfirm()
            const result = await promise

            expect(result).toBe(true)
            expect(confirm.state.isOpen).toBe(false)
        })
    })

    describe('Confirm Queue Concurrency Protection', () => {
        it('renders queue badge when queueCount is greater than zero', () => {
            const wrapper = mount(AppConfirmDialog, {
                props: {
                    modelValue: true,
                    title: 'Первое действие',
                    queueCount: 2
                },
                attachTo: attachTarget
            })

            const badge = document.querySelector('.app-confirm-dialog__queue-badge')
            expect(badge).not.toBeNull()
            expect(badge.textContent).toContain('+2 в очереди')
            wrapper.unmount()
        })

        it('queues parallel confirm calls and resolves both in FIFO order without leaking promises', async () => {
            const confirm = useConfirm()

            const p1 = confirm({ message: 'Первое действие' })
            const p2 = confirm({ message: 'Второе действие' })

            // First confirm is active
            expect(confirm.state.isOpen).toBe(true)
            expect(confirm.state.message).toBe('Первое действие')
            expect(confirm.state.queueCount).toBe(1)

            // Confirm first
            confirm.handleConfirm()
            const res1 = await p1
            expect(res1).toBe(true)

            // Second confirm automatically becomes active
            expect(confirm.state.isOpen).toBe(true)
            expect(confirm.state.message).toBe('Второе действие')
            expect(confirm.state.queueCount).toBe(0)

            // Cancel second
            confirm.handleCancel()
            const res2 = await p2
            expect(res2).toBe(false)

            // Now fully closed
            expect(confirm.state.isOpen).toBe(false)
        })

        it('queues parallel confirmAction calls and runs actions sequentially', async () => {
            const confirm = useConfirm()
            const order = []

            const action1 = vi.fn(async () => {
                order.push('action1')
                return { id: 1 }
            })
            const action2 = vi.fn(async () => {
                order.push('action2')
                return { id: 2 }
            })

            const p1 = confirmAction({ message: 'Первое', action: action1 })
            const p2 = confirmAction({ message: 'Второе', action: action2 })

            expect(confirm.state.message).toBe('Первое')
            expect(confirm.state.queueCount).toBe(1)
            expect(action1).not.toHaveBeenCalled()
            expect(action2).not.toHaveBeenCalled()

            // Confirm first
            await confirm.handleConfirm()
            const res1 = await p1
            expect(res1).toEqual({ id: 1 })
            expect(order).toEqual(['action1'])

            // Dialog now shows second action
            expect(confirm.state.isOpen).toBe(true)
            expect(confirm.state.message).toBe('Второе')
            expect(confirm.state.queueCount).toBe(0)

            // Confirm second
            await confirm.handleConfirm()
            const res2 = await p2
            expect(res2).toEqual({ id: 2 })
            expect(order).toEqual(['action1', 'action2'])

            expect(confirm.state.isOpen).toBe(false)
        })

        it('cancelAll cancels the active and all queued confirmations with false', async () => {
            const confirm = useConfirm()

            const p1 = confirm({ message: '1' })
            const p2 = confirm({ message: '2' })
            const p3 = confirm({ message: '3' })

            expect(confirm.state.queueCount).toBe(2)

            confirm.cancelAll()

            const [r1, r2, r3] = await Promise.all([p1, p2, p3])
            expect(r1).toBe(false)
            expect(r2).toBe(false)
            expect(r3).toBe(false)

            expect(confirm.state.isOpen).toBe(false)
            expect(confirm.state.queueCount).toBe(0)
        })
    })
})
