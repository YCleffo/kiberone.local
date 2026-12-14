import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import SystemAlertModal from '@/shared/ui/feedback/dialogs/SystemAlertModal.vue'

describe('SystemAlertModal.vue', () => {
    it('renders title, message, and accessibility attributes', () => {
        const wrapper = mount(SystemAlertModal, {
            props: {
                title: 'Внимание',
                message: 'Действие необратимо',
                titleId: 'test-title-id',
                messageId: 'test-msg-id',
                backdropClass: 'custom-backdrop'
            }
        })

        expect(wrapper.find('#test-title-id').text()).toBe('Внимание')
        expect(wrapper.find('#test-msg-id').text()).toBe('Действие необратимо')
        expect(wrapper.classes()).toContain('custom-backdrop')
        expect(wrapper.classes()).toContain('modal__system-backdrop')
        expect(wrapper.attributes('role')).toBe('alertdialog')
        expect(wrapper.attributes('aria-modal')).toBe('true')
    })

    it('emits confirm and cancel events when confirm/cancel buttons are clicked', async () => {
        const wrapper = mount(SystemAlertModal, {
            props: {
                title: 'Подтвердите',
                message: 'Удалить?',
                showConfirm: true,
                showCancel: true,
                confirmText: 'Да, удалить',
                cancelText: 'Отмена'
            }
        })

        const cancelBtn = wrapper.find('button.btn--danger')
        expect(cancelBtn.text()).toBe('Отмена')
        await cancelBtn.trigger('click')
        expect(wrapper.emitted('cancel')).toBeTruthy()

        const confirmBtn = wrapper.find('button.btn--primary')
        expect(confirmBtn.text()).toBe('Да, удалить')
        await confirmBtn.trigger('click')
        expect(wrapper.emitted('confirm')).toBeTruthy()
    })

    it('emits close event when close button is clicked', async () => {
        const wrapper = mount(SystemAlertModal, {
            props: {
                title: 'Ошибка',
                message: 'Что-то пошло не так',
                showClose: true,
                closeText: 'Закрыть окно'
            }
        })

        const closeBtn = wrapper.find('button.btn--danger')
        expect(closeBtn.text()).toBe('Закрыть окно')
        await closeBtn.trigger('click')
        expect(wrapper.emitted('close')).toBeTruthy()
    })

    it('emits close on backdrop click only if closeOnBackdrop is true', async () => {
        const wrapper = mount(SystemAlertModal, {
            props: {
                closeOnBackdrop: true
            }
        })

        await wrapper.trigger('pointerdown')
        await wrapper.trigger('click')
        expect(wrapper.emitted('close')).toBeTruthy()
    })

    it('does not close when pointer selection starts inside the dialog', async () => {
        const wrapper = mount(SystemAlertModal, {
            props: {
                closeOnBackdrop: true,
                message: 'Текст внутри окна'
            }
        })

        await wrapper.find('.modal__error__content').trigger('pointerdown')
        await wrapper.trigger('click')
        expect(wrapper.emitted('close')).toBeFalsy()
    })
})
