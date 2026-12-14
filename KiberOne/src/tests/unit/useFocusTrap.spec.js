import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { nextTick } from 'vue'
import { mount } from '@vue/test-utils'
import AppConfirmDialog from '@/shared/ui/feedback/dialogs/AppConfirmDialog.vue'

describe('modal focus trap', () => {
    let trigger

    beforeEach(() => {
        trigger = document.createElement('button')
        trigger.textContent = 'Открыть'
        document.body.appendChild(trigger)
        trigger.focus()
    })

    afterEach(() => {
        document.body.innerHTML = ''
    })

    it('focuses first focusable, cycles Tab, and restores focus on close', async () => {
        const wrapper = mount(AppConfirmDialog, {
            props: {
                modelValue: true,
                title: 'Тест фокуса',
                message: 'Проверка'
            },
            attachTo: document.body
        })

        await nextTick()
        await nextTick()

        const cancelButton = document.querySelector('.app-confirm-dialog__btn-cancel')
        const confirmButton = document.querySelector('.app-confirm-dialog__btn-confirm')
        expect(document.activeElement).toBe(cancelButton)

        confirmButton.focus()
        document.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true })
        )
        expect(document.activeElement).toBe(cancelButton)

        cancelButton.focus()
        document.dispatchEvent(
            new KeyboardEvent('keydown', {
                key: 'Tab',
                shiftKey: true,
                bubbles: true,
                cancelable: true
            })
        )
        expect(document.activeElement).toBe(confirmButton)

        await wrapper.setProps({ modelValue: false })
        await nextTick()
        expect(document.activeElement).toBe(trigger)
        wrapper.unmount()
    })
})
