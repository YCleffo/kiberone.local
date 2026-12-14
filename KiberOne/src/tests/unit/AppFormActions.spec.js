import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppFormActions from '@/shared/ui/actions/AppFormActions.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'

describe('AppFormActions.vue', () => {
    const defaultGlobal = {
        components: {
            AppButton
        }
    }

    it('renders submit button by default with text "Сохранить"', () => {
        const wrapper = mount(AppFormActions, {
            global: defaultGlobal
        })

        const buttons = wrapper.findAllComponents(AppButton)
        expect(buttons.length).toBe(1)
        expect(buttons[0].text()).toBe('Сохранить')
        expect(buttons[0].attributes('type')).toBe('submit')
        expect(buttons[0].classes()).toContain('h-80')
    })

    it('renders cancel and delete buttons when texts are provided', () => {
        const wrapper = mount(AppFormActions, {
            props: {
                submitText: 'Сохранить',
                cancelText: 'Отмена',
                deleteText: 'Удалить'
            },
            global: defaultGlobal
        })

        const buttons = wrapper.findAllComponents(AppButton)
        expect(buttons.length).toBe(3)
        expect(buttons[0].text()).toBe('Удалить')
        expect(buttons[1].text()).toBe('Отмена')
        expect(buttons[2].text()).toBe('Сохранить')
    })

    it('emits submit, cancel, and delete events on clicks', async () => {
        const wrapper = mount(AppFormActions, {
            props: {
                submitText: 'Сохранить',
                cancelText: 'Отмена',
                deleteText: 'Удалить'
            },
            global: defaultGlobal
        })

        const buttons = wrapper.findAllComponents(AppButton)
        await buttons[0].trigger('click')
        expect(wrapper.emitted('delete')).toHaveLength(1)

        await buttons[1].trigger('click')
        expect(wrapper.emitted('cancel')).toHaveLength(1)

        await buttons[2].trigger('click')
        expect(wrapper.emitted('submit')).toHaveLength(1)
    })

    it('disables cancel and delete and sets loading on submit during loading', () => {
        const wrapper = mount(AppFormActions, {
            props: {
                loading: true,
                submitText: 'Сохранить',
                cancelText: 'Отмена',
                deleteText: 'Удалить'
            },
            global: defaultGlobal
        })

        const buttons = wrapper.findAllComponents(AppButton)
        expect(buttons[0].props('disabled')).toBe(true) // delete
        expect(buttons[1].props('disabled')).toBe(true) // cancel
        expect(buttons[2].props('loading')).toBe(true)  // submit
    })

    it('applies the 44px height without a legacy font-size class', () => {
        const wrapper = mount(AppFormActions, {
            props: {
                height: 44,
                submitText: 'Сохранить',
                cancelText: 'Отмена'
            },
            global: defaultGlobal
        })

        const buttons = wrapper.findAllComponents(AppButton)
        buttons.forEach((btn) => {
            expect(btn.classes()).toContain('h-44')
            expect(btn.classes()).not.toContain('btn__smal-14')
        })
    })

    it('supports slots prepend and append', () => {
        const wrapper = mount(AppFormActions, {
            props: {
                submitText: 'Сохранить'
            },
            slots: {
                prepend: '<button class="custom-prepend">Предыдущий</button>',
                append: '<span class="custom-append">Дополнительно</span>'
            },
            global: defaultGlobal
        })

        expect(wrapper.find('.custom-prepend').exists()).toBe(true)
        expect(wrapper.find('.custom-append').exists()).toBe(true)
        expect(wrapper.text()).toContain('Сохранить')
    })

    it('supports overriding default slot entirely', () => {
        const wrapper = mount(AppFormActions, {
            slots: {
                default: '<button class="entirely-custom">Кастомная кнопка</button>'
            },
            global: defaultGlobal
        })

        expect(wrapper.find('.entirely-custom').exists()).toBe(true)
        expect(wrapper.findAllComponents(AppButton).length).toBe(0)
    })

    it('renders no submit button if submitText is empty string', () => {
        const wrapper = mount(AppFormActions, {
            props: {
                submitText: '',
                cancelText: 'Отмена'
            },
            global: defaultGlobal
        })

        const buttons = wrapper.findAllComponents(AppButton)
        expect(buttons.length).toBe(1)
        expect(buttons[0].text()).toBe('Отмена')
    })
})
