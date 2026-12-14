import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppModalHeader from '@/shared/ui/feedback/dialogs/AppModalHeader.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

describe('AppModalHeader.vue', () => {
    const defaultGlobal = {
        components: {
            AppButton,
            AppIcon
        }
    }

    it('renders title and close button by default', () => {
        const wrapper = mount(AppModalHeader, {
            props: {
                title: 'Заголовок окна'
            },
            global: defaultGlobal
        })

        expect(wrapper.text()).toContain('Заголовок окна')
        const closeBtn = wrapper.find('.close__btn')
        expect(closeBtn.exists()).toBe(true)
        expect(closeBtn.attributes('aria-label')).toBe('Закрыть окно')
    })

    it('emits close event when close button is clicked', async () => {
        const wrapper = mount(AppModalHeader, {
            props: {
                title: 'Тест закрытия'
            },
            global: defaultGlobal
        })

        const closeBtn = wrapper.find('.close__btn')
        await closeBtn.trigger('click')

        expect(wrapper.emitted('close')).toHaveLength(1)
    })

    it('hides close button when showClose is false', () => {
        const wrapper = mount(AppModalHeader, {
            props: {
                title: 'Без крестика',
                showClose: false
            },
            global: defaultGlobal
        })

        expect(wrapper.find('.close__btn').exists()).toBe(false)
    })

    it('renders subtitle when provided', () => {
        const wrapper = mount(AppModalHeader, {
            props: {
                title: 'Основной заголовок',
                subtitle: 'Дополнительное описание'
            },
            global: defaultGlobal
        })

        expect(wrapper.text()).toContain('Основной заголовок')
        expect(wrapper.text()).toContain('Дополнительное описание')
    })

    it('respects titleTag and titleId props', () => {
        const wrapper = mount(AppModalHeader, {
            props: {
                title: 'Заголовок H2',
                titleTag: 'h2',
                titleId: 'modal-title-custom'
            },
            global: defaultGlobal
        })

        const heading = wrapper.find('h2#modal-title-custom')
        expect(heading.exists()).toBe(true)
        expect(heading.text()).toBe('Заголовок H2')
    })

    it('supports slots: title, subtitle, prefix, actions, close', () => {
        const wrapper = mount(AppModalHeader, {
            slots: {
                prefix: '<span class="test-prefix">★</span>',
                title: '<span class="test-custom-title">Кастомный заголовок</span>',
                subtitle: '<span class="test-custom-subtitle">Кастомный подзаголовок</span>',
                actions: '<button class="test-action">Действие</button>',
                close: '<button class="test-custom-close">X</button>'
            },
            global: defaultGlobal
        })

        expect(wrapper.find('.test-prefix').exists()).toBe(true)
        expect(wrapper.find('.test-custom-title').exists()).toBe(true)
        expect(wrapper.find('.test-custom-subtitle').exists()).toBe(true)
        expect(wrapper.find('.test-action').exists()).toBe(true)
        expect(wrapper.find('.test-custom-close').exists()).toBe(true)
    })
})
