import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppBadge from '@/shared/ui/display/AppBadge.vue'

describe('AppBadge.vue', () => {
    it('renders default slot text and default classes', () => {
        const wrapper = mount(AppBadge, {
            slots: {
                default: 'Тьютор'
            }
        })

        expect(wrapper.classes()).toContain('app-badge')
        expect(wrapper.classes()).toContain('app-badge--default')
        expect(wrapper.classes()).toContain('app-badge--md')
        expect(wrapper.text()).toBe('Тьютор')
    })

    it('applies variant and size props correctly', () => {
        const wrapper = mount(AppBadge, {
            props: {
                variant: 'success',
                size: 'sm',
                pill: true
            },
            slots: {
                default: 'Онлайн'
            }
        })

        expect(wrapper.classes()).toContain('app-badge--success')
        expect(wrapper.classes()).toContain('app-badge--sm')
        expect(wrapper.classes()).toContain('app-badge--pill')
        expect(wrapper.text()).toBe('Онлайн')
    })

    it('renders dot when dot prop is true', () => {
        const wrapper = mount(AppBadge, {
            props: {
                variant: 'danger',
                dot: true,
                dotColor: 'red'
            },
            slots: {
                default: 'Не был'
            }
        })

        expect(wrapper.classes()).toContain('app-badge--dot')
        const dotEl = wrapper.find('.app-badge__dot')
        expect(dotEl.exists()).toBe(true)
        expect(dotEl.attributes('style')).toContain('background-color: red')
        expect(wrapper.text()).toBe('Не был')
    })

    it('renders icon when icon prop is provided', () => {
        const wrapper = mount(AppBadge, {
            props: {
                icon: 'check',
                iconSize: 12
            },
            global: {
                stubs: ['AppIcon']
            },
            slots: {
                default: 'Готово'
            }
        })

        const iconEl = wrapper.find('.app-badge__icon')
        expect(iconEl.exists()).toBe(true)
        expect(iconEl.attributes('name')).toBe('check')
        expect(iconEl.attributes('size')).toBe('12')
    })

    it('supports custom slots for dot and icon', () => {
        const wrapper = mount(AppBadge, {
            slots: {
                dot: '<span class="custom-pulse-dot" />',
                icon: '<svg class="custom-svg" />',
                default: 'Кастомный'
            }
        })

        expect(wrapper.find('.custom-pulse-dot').exists()).toBe(true)
        expect(wrapper.find('.custom-svg').exists()).toBe(true)
        expect(wrapper.text()).toBe('Кастомный')
    })
})
