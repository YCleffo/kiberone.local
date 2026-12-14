import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppCheckboxGroup from '@/shared/ui/forms/choices/AppCheckboxGroup.vue'

describe('AppCheckboxGroup.vue', () => {
    const mockGroups = [
        { id: 1, name: 'Группа 1' },
        { id: 2, name: 'Группа 2' },
        { id: 3, name: 'Группа 3', disabled: true }
    ]

    it('renders all items and marks selected item active', () => {
        const wrapper = mount(AppCheckboxGroup, {
            props: {
                modelValue: [2],
                items: mockGroups
            }
        })

        const items = wrapper.findAll('.app-checkbox-group__item')
        expect(items).toHaveLength(3)
        expect(items[0].classes()).not.toContain('active')
        expect(items[1].classes()).toContain('active')
        expect(items[0].text()).toContain('Группа 1')
        expect(items[1].text()).toContain('Группа 2')
    })

    it('emits update:modelValue with added id when clicking an unchecked item', async () => {
        const wrapper = mount(AppCheckboxGroup, {
            props: {
                modelValue: [1],
                items: mockGroups
            }
        })

        const items = wrapper.findAll('.app-checkbox-group__item')
        await items[1].trigger('click')

        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')[0][0]).toEqual([1, 2])
        expect(wrapper.emitted('change')).toBeTruthy()
        expect(wrapper.emitted('change')[0][0].checked).toBe(true)
        expect(wrapper.emitted('change')[0][0].value).toEqual([1, 2])
    })

    it('emits update:modelValue without id when clicking a checked item', async () => {
        const wrapper = mount(AppCheckboxGroup, {
            props: {
                modelValue: [1, 2],
                items: mockGroups
            }
        })

        const items = wrapper.findAll('.app-checkbox-group__item')
        await items[0].trigger('click')

        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')[0][0]).toEqual([2])
        expect(wrapper.emitted('change')[0][0].checked).toBe(false)
    })

    it('does not toggle disabled item', async () => {
        const wrapper = mount(AppCheckboxGroup, {
            props: {
                modelValue: [1],
                items: mockGroups
            }
        })

        const items = wrapper.findAll('.app-checkbox-group__item')
        await items[2].trigger('click')

        expect(wrapper.emitted('update:modelValue')).toBeFalsy()
    })

    it('filters items when searchable is enabled', async () => {
        const wrapper = mount(AppCheckboxGroup, {
            props: {
                modelValue: [],
                items: mockGroups,
                searchable: true
            }
        })

        const searchInput = wrapper.find('.app-checkbox-group__search input')
        expect(searchInput.exists()).toBe(true)

        await searchInput.setValue('Группа 2')
        const items = wrapper.findAll('.app-checkbox-group__item')
        expect(items).toHaveLength(1)
        expect(items[0].text()).toContain('Группа 2')
    })

    it('handles select-all toggle', async () => {
        const wrapper = mount(AppCheckboxGroup, {
            props: {
                modelValue: [],
                items: [
                    { id: 10, name: 'Элемент 1' },
                    { id: 20, name: 'Элемент 2' }
                ],
                showSelectAll: true
            }
        })

        const selectAllBar = wrapper.find('.app-checkbox-group__select-all')
        expect(selectAllBar.exists()).toBe(true)

        await selectAllBar.trigger('click')
        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')[0][0]).toEqual(['10', '20'])

        // Now update prop to full selection and toggle off
        await wrapper.setProps({ modelValue: [10, 20] })
        await selectAllBar.trigger('click')
        expect(wrapper.emitted('update:modelValue')[1][0]).toEqual([])
    })

    it('renders empty state when no items match search', async () => {
        const wrapper = mount(AppCheckboxGroup, {
            props: {
                modelValue: [],
                items: mockGroups,
                searchable: true,
                emptyTitle: 'Ничего не найдено'
            }
        })

        const searchInput = wrapper.find('.app-checkbox-group__search input')
        await searchInput.setValue('Несуществующая группа')

        expect(wrapper.findAll('.app-checkbox-group__item')).toHaveLength(0)
        expect(wrapper.text()).toContain('Ничего не найдено')
    })

    it('supports custom slots for items', () => {
        const wrapper = mount(AppCheckboxGroup, {
            props: {
                modelValue: [],
                items: [{ id: 1, name: 'Пользователь' }]
            },
            slots: {
                item: '<div class="custom-card">{{ params.label }}</div>'
            }
        })

        expect(wrapper.find('.custom-card').exists()).toBe(true)
        expect(wrapper.find('.custom-card').text()).toBe('Пользователь')
    })
})
