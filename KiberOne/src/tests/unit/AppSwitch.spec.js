import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppSwitch from '@/shared/ui/forms/choices/AppSwitch.vue'
import AppSpinner from '@/shared/ui/feedback/status/AppSpinner.vue'

describe('AppSwitch.vue', () => {
    const defaultGlobal = {
        components: {
            AppSpinner
        },
        directives: {
            vibrate: () => {}
        }
    }

    it('renders switch button with role="switch" and aria-checked="false" by default', () => {
        const wrapper = mount(AppSwitch, {
            props: {
                modelValue: false
            },
            global: defaultGlobal
        })

        const btn = wrapper.find('button[role="switch"]')
        expect(btn.exists()).toBe(true)
        expect(btn.attributes('aria-checked')).toBe('false')
        expect(btn.classes()).not.toContain('app-switch--checked')
    })

    it('renders active state when modelValue is true', () => {
        const wrapper = mount(AppSwitch, {
            props: {
                modelValue: true
            },
            global: defaultGlobal
        })

        const btn = wrapper.find('button[role="switch"]')
        expect(btn.attributes('aria-checked')).toBe('true')
        expect(btn.classes()).toContain('app-switch--checked')
    })

    it('emits update:modelValue and change when clicked', async () => {
        const wrapper = mount(AppSwitch, {
            props: {
                modelValue: false
            },
            global: defaultGlobal
        })

        await wrapper.trigger('click')

        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')[0]).toEqual([true])
        expect(wrapper.emitted('change')).toBeTruthy()
        expect(wrapper.emitted('change')[0]).toEqual([true])
    })

    it('toggles on Space and Enter keydown', async () => {
        const wrapper = mount(AppSwitch, {
            props: {
                modelValue: false
            },
            global: defaultGlobal
        })

        const btn = wrapper.find('button[role="switch"]')
        await btn.trigger('keydown', { key: ' ' })
        expect(wrapper.emitted('update:modelValue')).toHaveLength(1)

        await btn.trigger('keydown', { key: 'Enter' })
        expect(wrapper.emitted('update:modelValue')).toHaveLength(2)
    })

    it('does not toggle when disabled is true', async () => {
        const wrapper = mount(AppSwitch, {
            props: {
                modelValue: false,
                disabled: true
            },
            global: defaultGlobal
        })

        await wrapper.trigger('click')
        expect(wrapper.emitted('update:modelValue')).toBeFalsy()

        const btn = wrapper.find('button[role="switch"]')
        expect(btn.attributes('disabled')).toBeDefined()
    })

    it('renders label and description with left/right positions', () => {
        const wrapperLeft = mount(AppSwitch, {
            props: {
                label: 'Темная тема',
                description: 'Включить ночной режим',
                labelPosition: 'left'
            },
            global: defaultGlobal
        })

        expect(wrapperLeft.text()).toContain('Темная тема')
        expect(wrapperLeft.text()).toContain('Включить ночной режим')

        const wrapperRight = mount(AppSwitch, {
            props: {
                label: 'Справа',
                labelPosition: 'right'
            },
            global: defaultGlobal
        })

        expect(wrapperRight.text()).toContain('Справа')
    })

    it('supports sizes sm, md, lg', () => {
        const wrapperSm = mount(AppSwitch, {
            props: { size: 'sm' },
            global: defaultGlobal
        })
        expect(wrapperSm.find('.app-switch--sm').exists()).toBe(true)

        const wrapperLg = mount(AppSwitch, {
            props: { size: 'lg' },
            global: defaultGlobal
        })
        expect(wrapperLg.find('.app-switch--lg').exists()).toBe(true)
    })

    it('shows AppSpinner when loading is true', () => {
        const wrapper = mount(AppSwitch, {
            props: {
                loading: true
            },
            global: defaultGlobal
        })

        expect(wrapper.findComponent(AppSpinner).exists()).toBe(true)
    })

    it('applies custom color when checked', () => {
        const wrapper = mount(AppSwitch, {
            props: {
                modelValue: true,
                color: '#22c55e'
            },
            global: defaultGlobal
        })

        const btn = wrapper.find('button[role="switch"]')
        expect(btn.attributes('style')).toContain('background-color: rgb(34, 197, 94);')
    })
})
