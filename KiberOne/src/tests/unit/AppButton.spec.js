import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import AppButton from '../../shared/ui/actions/AppButton.vue'

const mountButton = (props = {}, slots = {}) =>
    mount(AppButton, {
        props,
        slots,
        global: {
            directives: { vibrate: {} },
            stubs: {
                AppIcon: { template: '<i class="stub-icon" />' },
                AppSpinner: { template: '<i class="stub-spinner" />' }
            }
        }
    })

describe('AppButton', () => {
    it('leaves custom controls unstyled by default', () => {
        const wrapper = mountButton({}, { default: '<svg class="custom-icon" />' })

        expect(wrapper.classes()).toContain('btn--unstyled')
        expect(wrapper.find('.btn__content').exists()).toBe(false)
        expect(wrapper.find('.custom-icon').exists()).toBe(true)
    })

    it('applies standard geometry only for an explicit variant', () => {
        const wrapper = mountButton(
            { variant: 'primary', size: 'lg', block: true },
            { default: 'Сохранить' }
        )

        expect(wrapper.classes()).toEqual(
            expect.arrayContaining(['btn--primary', 'btn--lg', 'btn--block'])
        )
        expect(wrapper.find('.btn__content').exists()).toBe(false)
        expect(wrapper.text()).toBe('Сохранить')
    })

    it('supports a stable icon-only size', () => {
        const wrapper = mountButton({ variant: 'ghost', iconOnly: true, icon: 'edit' })

        expect(wrapper.classes()).toContain('btn--icon-only')
        expect(wrapper.find('.stub-icon').exists()).toBe(true)
    })
})
