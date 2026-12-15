import { afterEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import AppActionSelect from '@/shared/ui/forms/choices/AppActionSelect.vue'

const options = [
    { value: 'move', label: 'Сменить группу' },
    { value: 'status', label: 'Изменить статус' }
]

afterEach(() => {
    document.body.innerHTML = ''
    document.head.innerHTML = ''
})

describe('AppActionSelect.vue', () => {
    it('renders compact two-icon trigger without label text', async () => {
        const wrapper = mount(AppActionSelect, {
            props: {
                modelValue: null,
                options,
                label: 'Сначала выберите действие',
                userId: 'students-bulk-action',
                compact: true
            }
        })

        const header = wrapper.find('.select-header')
        expect(header.exists()).toBe(true)
        expect(header.classes()).toContain('select-header--compact')
        expect(header.find('.select-label').exists()).toBe(false)
        expect(header.find('.icon-list').exists()).toBe(true)
        expect(header.find('.icon-arrow-down').exists()).toBe(true)
        expect(header.attributes('aria-label')).toBe('Сначала выберите действие')

        await header.trigger('click')
        await nextTick()
        expect(header.classes()).toContain('active')
        expect(header.find('.select-icon').classes()).toContain('select-icon--open')

        const dropdown = document.body.querySelector('.select-dropdown')
        expect(dropdown).not.toBeNull()
        expect(dropdown.getAttribute('style')).toContain('width: 240px')

        const option = document.body.querySelector('.select-option')
        option.click()
        await nextTick()
        expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['move'])
        wrapper.unmount()
    })

    it('keeps the full text trigger when compact is not set', () => {
        const wrapper = mount(AppActionSelect, {
            props: {
                modelValue: 'status',
                options,
                label: 'Выберите действие',
                userId: 'select'
            }
        })

        expect(wrapper.find('.select-label').text()).toBe('Изменить статус')
        expect(wrapper.find('.select-header--compact').exists()).toBe(false)
        wrapper.unmount()
    })
})
