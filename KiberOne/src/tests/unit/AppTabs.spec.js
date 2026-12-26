import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'

describe('AppTabs.vue', () => {
    const defaultItems = [
        { value: 'history', label: 'История' },
        { value: 'charts', label: 'Графики' },
        { value: 'records', label: 'Рекорды', badge: 3 }
    ]

    it('renders tabs with correct roles, labels and attributes', () => {
        const wrapper = mount(AppTabs, {
            props: {
                modelValue: 'history',
                items: defaultItems
            }
        })

        expect(wrapper.attributes('role')).toBe('tablist')
        const tabs = wrapper.findAll('button[role="tab"]')
        expect(tabs).toHaveLength(3)
        expect(tabs[0].text()).toContain('История')
        expect(tabs[1].text()).toContain('Графики')
        expect(tabs[2].text()).toContain('Рекорды')

        // First tab active
        expect(tabs[0].classes()).toContain('app-tabs__item--active')
        expect(tabs[0].classes()).toContain('active')
        expect(tabs[0].attributes('aria-selected')).toBe('true')

        // Second tab inactive
        expect(tabs[1].classes()).not.toContain('app-tabs__item--active')
        expect(tabs[1].attributes('aria-selected')).toBe('false')
    })

    it('emits update:modelValue and change when tab is clicked', async () => {
        const wrapper = mount(AppTabs, {
            props: {
                modelValue: 'history',
                items: defaultItems
            }
        })

        const tabs = wrapper.findAll('button[role="tab"]')
        await tabs[1].trigger('click')

        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')[0]).toEqual(['charts'])

        expect(wrapper.emitted('change')).toBeTruthy()
        expect(wrapper.emitted('change')[0][0].value).toBe('charts')
        expect(wrapper.emitted('change')[0][0].index).toBe(1)
    })

    it('handles string array items', async () => {
        const stringItems = ['Общее', 'Безопасность', 'Уведомления']
        const wrapper = mount(AppTabs, {
            props: {
                modelValue: 'Безопасность',
                items: stringItems
            }
        })

        const tabs = wrapper.findAll('button[role="tab"]')
        expect(tabs).toHaveLength(3)
        expect(tabs[1].classes()).toContain('app-tabs__item--active')

        await tabs[2].trigger('click')
        expect(wrapper.emitted('update:modelValue')[0]).toEqual(['Уведомления'])
    })

    it('does not emit click when tab or component is disabled', async () => {
        const items = [
            { value: 'tab1', label: 'Вкладка 1' },
            { value: 'tab2', label: 'Вкладка 2', disabled: true }
        ]

        const wrapper = mount(AppTabs, {
            props: {
                modelValue: 'tab1',
                items
            }
        })

        const tabs = wrapper.findAll('button[role="tab"]')
        expect(tabs[1].attributes('disabled')).toBeDefined()
        await tabs[1].trigger('click')
        expect(wrapper.emitted('update:modelValue')).toBeFalsy()
    })

    it('applies variant, size and itemClass props', () => {
        const wrapper = mount(AppTabs, {
            props: {
                modelValue: 'tab1',
                items: [{ value: 'tab1', label: 'Вкладка' }],
                variant: 'pills',
                size: 'lg',
                itemClass: 'custom-tab-btn'
            }
        })

        expect(wrapper.classes()).toContain('app-tabs--pills')
        expect(wrapper.classes()).toContain('app-tabs--lg')
        const tab = wrapper.find('button[role="tab"]')
        expect(tab.classes()).toContain('custom-tab-btn')
    })

    it('selects each crossed tab before release and ignores the trailing click', async () => {
        const wrapper = mount(AppTabs, {
            props: { modelValue: 0, items: [0, 1, 2, 3, 4, 5, 6, 7], variant: 'pills' }
        })
        const tabs = wrapper.findAll('[role=tab]')
        tabs.forEach((tab, index) => {
            tab.element.getBoundingClientRect = () => ({
                left: index * 40, right: index * 40 + 40, top: 0, bottom: 40, width: 40, height: 40
            })
        })
        const pointer = (target, type, clientX) => {
            target.element.dispatchEvent(new MouseEvent(type, { bubbles: true, clientX, clientY: 20 }))
        }
        pointer(tabs[0], 'pointerdown', 20)
        pointer(wrapper, 'pointermove', 300)
        expect(wrapper.emitted('update:modelValue')).toEqual([[1], [2], [3], [4], [5], [6], [7]])
        pointer(wrapper, 'pointermove', 300)
        pointer(wrapper, 'pointerup', 300)
        await tabs[0].trigger('click', { detail: 1 })
        expect(wrapper.emitted('change')).toHaveLength(7)
        await tabs[0].trigger('click')
        expect(wrapper.emitted('update:modelValue').at(-1)).toEqual([0])
        wrapper.unmount()
    })

    it('supports custom slots', () => {
        const wrapper = mount(AppTabs, {
            props: {
                modelValue: 'history',
                items: defaultItems
            },
            slots: {
                item: '<span class="custom-slot-item">{{ params.item.label }} (slot)</span>'
            }
        })

        expect(wrapper.find('.custom-slot-item').exists()).toBe(true)
        expect(wrapper.text()).toContain('История (slot)')
    })
})
