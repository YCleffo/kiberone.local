import { describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { mount } from '@vue/test-utils'
import SettingsRow from '@/shared/ui/forms/fields/SettingsRow.vue'

describe('SettingsRow.vue', () => {
    const defaultStubs = {
        teleport: true,
        AppIcon: {
            template: '<span class="app-icon-stub" :data-name="name" />',
            props: ['name']
        },
        AppCheckbox: {
            template:
                '<input type="checkbox" :checked="modelValue" @change="$emit(\'update:modelValue\', !modelValue)" class="app-checkbox-stub" />',
            props: ['modelValue'],
            emits: ['update:modelValue']
        }
    }

    it('renders label and shows description tooltip on hover', async () => {
        const wrapper = mount(SettingsRow, {
            props: {
                label: 'Тестовая настройка',
                description: 'Описание настройки',
                type: 'switch',
                checked: false
            },
            global: { stubs: defaultStubs }
        })

        expect(wrapper.text()).toContain('Тестовая настройка')
        expect(wrapper.text()).not.toContain('Описание настройки')
        expect(wrapper.find('.settings-help-icon').exists()).toBe(true)

        vi.useFakeTimers()
        try {
            await wrapper.find('.tooltip-container').trigger('mouseenter')
            await vi.advanceTimersByTimeAsync(99)
            expect(wrapper.text()).not.toContain('Описание настройки')
            await vi.advanceTimersByTimeAsync(1)
            await nextTick()
            expect(wrapper.text()).toContain('Описание настройки')
            await wrapper.find('.tooltip-container').trigger('mouseleave')
            expect(wrapper.text()).not.toContain('Описание настройки')
        } finally {
            wrapper.unmount()
            vi.useRealTimers()
        }
    })

    it('toggles switch when clicking on the row outside the checkbox', async () => {
        const wrapper = mount(SettingsRow, {
            props: {
                label: 'Тестовый свитч',
                type: 'switch',
                checked: false
            },
            global: { stubs: defaultStubs }
        })

        await wrapper.trigger('click')
        expect(wrapper.classes()).toContain('pointer')
        expect(wrapper.emitted('update:checked')).toEqual([[true]])
    })

    it('renders button with icon prop without manual slot', () => {
        const wrapper = mount(SettingsRow, {
            props: {
                label: 'Сброс',
                type: 'button',
                buttonText: 'Сбросить',
                icon: 'refresh'
            },
            global: { stubs: defaultStubs }
        })

        expect(wrapper.text()).toContain('Сбросить')
        const icon = wrapper.find('.app-icon-stub')
        expect(icon.exists()).toBe(true)
        expect(icon.attributes('data-name')).toBe('refresh')
    })

    it('emits action when clicking on picker row', async () => {
        const wrapper = mount(SettingsRow, {
            props: {
                label: 'Тема',
                type: 'picker',
                value: 'Темная'
            },
            global: { stubs: defaultStubs }
        })

        await wrapper.trigger('click')
        expect(wrapper.classes()).toContain('pointer')
        expect(wrapper.emitted('action')).toBeDefined()
    })

    it('renders slider layout and updates value', async () => {
        const wrapper = mount(SettingsRow, {
            props: {
                label: 'Громкость',
                type: 'slider',
                value: 50,
                min: 0,
                max: 100,
                valueLabel: '50%'
            },
            global: { stubs: defaultStubs }
        })

        expect(wrapper.text()).toContain('50%')
        const sliderInput = wrapper.find('input[type="range"]')
        expect(sliderInput.exists()).toBe(true)
        const focusSlider = vi.spyOn(sliderInput.element, 'focus')
        await wrapper.find('.settings-label').trigger('click')
        expect(focusSlider).toHaveBeenCalledOnce()

        await sliderInput.setValue('75')
        expect(wrapper.emitted('update:value')).toEqual([[75]])
    })

    it('uses the shared controlled number input for numeric settings with minus and plus icons', async () => {
        const wrapper = mount(SettingsRow, {
            props: {
                label: 'Записей на страницу',
                type: 'number',
                value: 100,
                min: 5,
                max: 500
            },
            global: { stubs: defaultStubs }
        })

        expect(wrapper.find('.app-number-input--controlled').exists()).toBe(true)
        expect(wrapper.classes()).toContain('pointer')
        const focusNumber = vi.spyOn(wrapper.find('input').element, 'focus')
        await wrapper.find('.settings-label').trigger('click')
        expect(focusNumber).toHaveBeenCalledOnce()
        const stepButtons = wrapper.findAll('.app-number-input__step')
        expect(stepButtons).toHaveLength(2)

        const icons = wrapper.findAll('.app-number-input__step .app-icon-stub')
        expect(icons).toHaveLength(2)
        expect(icons[0].attributes('data-name')).toBe('minus')
        expect(icons[1].attributes('data-name')).toBe('plus')

        // Does not render reset button when not resettable
        expect(wrapper.find('.settings-reset-icon-btn').exists()).toBe(false)

        await stepButtons[1].trigger('click')
        expect(wrapper.emitted('update:value')).toEqual([['101']])
    })

    it('renders and triggers reset button only when resettable is true', async () => {
        const wrapper = mount(SettingsRow, {
            props: {
                label: 'Цвет волн',
                type: 'color',
                value: '#ff0000',
                resettable: true
            },
            global: { stubs: defaultStubs }
        })

        const resetBtn = wrapper.find('.settings-reset-icon-btn')
        expect(resetBtn.exists()).toBe(true)
        await resetBtn.trigger('click')
        expect(wrapper.emitted('reset')).toBeDefined()
    })

    it('applies compact slider layout class only for compact sliders', () => {
        const compact = mount(SettingsRow, {
            props: {
                label: 'Скругления',
                type: 'slider',
                value: 12,
                min: 0,
                max: 24,
                compact: true,
                valueLabel: '12px'
            },
            global: { stubs: defaultStubs }
        })
        expect(compact.classes()).toContain('slider-row-layout--compact')

        const regular = mount(SettingsRow, {
            props: {
                label: 'Громкость',
                type: 'slider',
                value: 50
            },
            global: { stubs: defaultStubs }
        })
        expect(regular.classes()).not.toContain('slider-row-layout--compact')
        expect(regular.classes()).toContain('pointer')
    })
})
