import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'

describe('AppSelect.vue', () => {
    const defaultOptions = [
        { value: '1', label: 'Опция 1' },
        { value: '2', label: 'Опция 2' },
        { value: '3', label: 'Опция 3' }
    ]

    it('renders with label and placeholder', () => {
        const wrapper = mount(AppSelect, {
            props: {
                label: 'Группа',
                placeholder: 'Выберите группу',
                options: defaultOptions,
                modelValue: null
            }
        })

        expect(wrapper.find('.app-select-label').text()).toBe('Группа')
        expect(wrapper.find('.app-select-placeholder').text()).toBe('Выберите группу')
    })

    it('renders selected value label correctly', () => {
        const wrapper = mount(AppSelect, {
            props: {
                label: 'Группа',
                options: defaultOptions,
                modelValue: '2'
            }
        })

        expect(wrapper.find('.app-select-single').text()).toBe('Опция 2')
    })

    it('renders error message when error prop is provided', () => {
        const wrapper = mount(AppSelect, {
            props: {
                label: 'Статус',
                error: 'Поле обязательно для заполнения',
                options: defaultOptions
            }
        })

        expect(wrapper.find('.app-select-error').text()).toBe('Поле обязательно для заполнения')
        expect(wrapper.find('.app-select-wrapper').classes()).toContain('has-error')
    })

    it('renders hint message when hint prop is provided and no error', () => {
        const wrapper = mount(AppSelect, {
            props: {
                label: 'Статус',
                hint: 'Выберите один из статусов',
                options: defaultOptions
            }
        })

        expect(wrapper.find('.app-select-hint').text()).toBe('Выберите один из статусов')
    })

    it('applies disabled state when disabled prop is true', () => {
        const wrapper = mount(AppSelect, {
            props: {
                label: 'Группа',
                disabled: true,
                options: defaultOptions
            }
        })

        expect(wrapper.find('.app-select-trigger').attributes('aria-disabled')).toBe('true')
        expect(wrapper.find('.app-select-trigger').attributes('tabindex')).toBe('-1')
    })

    it('emits update:modelValue and change when option is selected', async () => {
        const wrapper = mount(AppSelect, {
            props: {
                options: defaultOptions,
                modelValue: null
            },
            attachTo: document.body
        })

        // Open dropdown
        await wrapper.find('.app-select-trigger').trigger('click')

        const options = document.querySelectorAll('.app-select-option')
        expect(options.length).toBe(3)

        // Click second option
        options[1].dispatchEvent(new MouseEvent('click', { bubbles: true }))
        await wrapper.vm.$nextTick()

        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')[0]).toEqual(['2'])
        expect(wrapper.emitted('change')).toBeTruthy()
        expect(wrapper.emitted('change')[0]).toEqual(['2'])
        expect(wrapper.find('.app-select-trigger').attributes('aria-expanded')).toBe('false')

        wrapper.unmount()
    })

    it('can retain the single-select list for inline actions', async () => {
        const wrapper = mount(AppSelect, {
            props: {
                options: defaultOptions,
                modelValue: '1',
                keepOpenOnSelect: true
            },
            attachTo: document.body
        })

        try {
            await wrapper.find('.app-select-trigger').trigger('click')
            document.querySelectorAll('.app-select-option')[1].dispatchEvent(
                new MouseEvent('click', { bubbles: true })
            )
            await wrapper.setProps({ modelValue: '2' })
            expect(wrapper.emitted('update:modelValue')[0]).toEqual(['2'])
            expect(wrapper.find('.app-select-trigger').attributes('aria-expanded')).toBe('true')
            expect(document.querySelectorAll('.app-select-option')[1].getAttribute('aria-selected')).toBe('true')
        } finally {
            wrapper.unmount()
        }
    })

    it('handles multiple selection with chips', async () => {
        const wrapper = mount(AppSelect, {
            props: {
                multiple: true,
                options: defaultOptions,
                modelValue: ['1', '3']
            }
        })

        const chips = wrapper.findAll('.app-select-chip')
        expect(chips.length).toBe(2)
        expect(chips[0].text()).toContain('Опция 1')
        expect(chips[1].text()).toContain('Опция 3')
    })
})
