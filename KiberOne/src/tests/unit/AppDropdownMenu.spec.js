import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import AppDropdownMenu from '@/shared/ui/navigation/menus/AppDropdownMenu.vue'

describe('AppDropdownMenu.vue', () => {
    it('renders default trigger button with icon and closed state', () => {
        const wrapper = mount(AppDropdownMenu, {
            props: {
                ariaLabel: 'Меню действий'
            }
        })

        const trigger = wrapper.find('.app-dropdown-menu__trigger')
        expect(trigger.exists()).toBe(true)
        expect(trigger.attributes('aria-expanded')).toBe('false')
        expect(trigger.attributes('aria-haspopup')).toBe('menu')
        expect(wrapper.find('.app-dropdown-menu__panel').exists()).toBe(false)
    })

    it('toggles dropdown panel on trigger click', async () => {
        const wrapper = mount(AppDropdownMenu, {
            props: {
                items: [
                    { label: 'Пункт 1', action: vi.fn() },
                    { label: 'Пункт 2', action: vi.fn() }
                ]
            }
        })

        const trigger = wrapper.find('.app-dropdown-menu__trigger')
        await trigger.trigger('click')

        expect(wrapper.find('.app-dropdown-menu__panel').exists()).toBe(true)
        expect(trigger.attributes('aria-expanded')).toBe('true')
        expect(wrapper.emitted('open')).toBeTruthy()

        await trigger.trigger('click')
        expect(wrapper.find('.app-dropdown-menu__panel').exists()).toBe(false)
        expect(wrapper.emitted('close')).toBeTruthy()
    })

    it('renders items with labels, icons, dividers and skips hidden items', async () => {
        const wrapper = mount(AppDropdownMenu, {
            props: {
                modelValue: true,
                items: [
                    { label: 'Редактировать', icon: 'edit' },
                    { divider: true },
                    { label: 'Скрытый 1', hidden: true },
                    { label: 'Скрытый 2', hidden: () => true },
                    { label: 'Удалить', icon: 'trash', danger: true, badge: '5' }
                ]
            }
        })

        const panel = wrapper.find('.app-dropdown-menu__panel')
        expect(panel.exists()).toBe(true)

        const items = wrapper.findAll('.app-dropdown-menu__item')
        expect(items.length).toBe(2)
        expect(items[0].text()).toContain('Редактировать')
        expect(items[1].text()).toContain('Удалить')
        expect(items[1].classes()).toContain('app-dropdown-menu__item--danger')
        expect(wrapper.find('.app-dropdown-menu__divider').exists()).toBe(true)
    })

    it('calls item action and closes menu on item click', async () => {
        const actionSpy = vi.fn()
        const wrapper = mount(AppDropdownMenu, {
            props: {
                items: [{ label: 'Сохранить', action: actionSpy }]
            }
        })

        await wrapper.find('.app-dropdown-menu__trigger').trigger('click')
        const itemBtn = wrapper.find('.app-dropdown-menu__item')
        await itemBtn.trigger('click')

        expect(actionSpy).toHaveBeenCalled()
        expect(wrapper.emitted('select')).toBeTruthy()
        expect(wrapper.find('.app-dropdown-menu__panel').exists()).toBe(false)
    })

    it('does not trigger action or close when disabled item is clicked', async () => {
        const actionSpy = vi.fn()
        const wrapper = mount(AppDropdownMenu, {
            props: {
                items: [{ label: 'Недоступно', disabled: true, action: actionSpy }]
            }
        })

        await wrapper.find('.app-dropdown-menu__trigger').trigger('click')
        const itemBtn = wrapper.find('.app-dropdown-menu__item')
        await itemBtn.trigger('click')

        expect(actionSpy).not.toHaveBeenCalled()
        expect(wrapper.find('.app-dropdown-menu__panel').exists()).toBe(true)
    })

    it('supports custom trigger slot', async () => {
        const wrapper = mount(AppDropdownMenu, {
            slots: {
                trigger:
                    '<button class="my-custom-btn" @click="params.toggle">Кастомная кнопка</button>'
            }
        })

        const customBtn = wrapper.find('.my-custom-btn')
        expect(customBtn.exists()).toBe(true)
        expect(customBtn.text()).toBe('Кастомная кнопка')
    })

    it('closes on escape keydown', async () => {
        const wrapper = mount(AppDropdownMenu, {
            props: {
                items: [{ label: 'Пункт 1' }]
            },
            attachTo: document.body
        })

        await wrapper.find('.app-dropdown-menu__trigger').trigger('click')
        expect(wrapper.find('.app-dropdown-menu__panel').exists()).toBe(true)

        const event = new KeyboardEvent('keydown', { key: 'Escape' })
        document.dispatchEvent(event)
        await wrapper.vm.$nextTick()

        expect(wrapper.find('.app-dropdown-menu__panel').exists()).toBe(false)
        wrapper.unmount()
    })

    it('closes on click outside', async () => {
        const wrapper = mount(AppDropdownMenu, {
            props: {
                items: [{ label: 'Пункт 1' }]
            },
            attachTo: document.body
        })

        await wrapper.find('.app-dropdown-menu__trigger').trigger('click')
        expect(wrapper.find('.app-dropdown-menu__panel').exists()).toBe(true)

        document.body.click()
        await wrapper.vm.$nextTick()

        expect(wrapper.find('.app-dropdown-menu__panel').exists()).toBe(false)
        wrapper.unmount()
    })

    it('supports controlled v-model open state', async () => {
        const wrapper = mount(AppDropdownMenu, {
            props: {
                modelValue: false,
                'onUpdate:modelValue': (val) => wrapper.setProps({ modelValue: val }),
                items: [{ label: 'Действие' }]
            }
        })

        expect(wrapper.find('.app-dropdown-menu__panel').exists()).toBe(false)
        await wrapper.find('.app-dropdown-menu__trigger').trigger('click')
        expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([true])
    })

    it('supports teleport to body', async () => {
        const wrapper = mount(AppDropdownMenu, {
            props: {
                teleport: true,
                items: [{ label: 'Телепортированный пункт' }]
            },
            attachTo: document.body
        })

        await wrapper.find('.app-dropdown-menu__trigger').trigger('click')
        const panel = document.body.querySelector('.app-dropdown-menu__panel--teleported')
        expect(panel).not.toBeNull()
        expect(panel.textContent).toContain('Телепортированный пункт')
        wrapper.unmount()
    })
})
