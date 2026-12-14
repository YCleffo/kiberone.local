import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'

describe('AppTextarea.vue', () => {
    it('renders textarea with label, placeholder, and modelValue', () => {
        const wrapper = mount(AppTextarea, {
            props: {
                modelValue: 'Привет мир',
                label: 'Описание задачи',
                placeholder: 'Введите описание...',
                rows: 5
            }
        })

        expect(wrapper.find('.app-textarea-label').text()).toBe('Описание задачи')
        const textarea = wrapper.find('textarea')
        expect(textarea.exists()).toBe(true)
        expect(textarea.element.value).toBe('Привет мир')
        expect(textarea.attributes('placeholder')).toBe('Введите описание...')
        expect(textarea.attributes('rows')).toBe('5')
    })

    it('emits update:modelValue when typing', async () => {
        const wrapper = mount(AppTextarea, {
            props: {
                modelValue: ''
            }
        })

        const textarea = wrapper.find('textarea')
        await textarea.setValue('Новый текст')

        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')[0][0]).toBe('Новый текст')
    })

    it('displays character counter when showCounter and maxlength are set', async () => {
        const wrapper = mount(AppTextarea, {
            props: {
                modelValue: 'Тест',
                maxlength: 100,
                showCounter: true
            }
        })

        const counter = wrapper.find('.app-textarea-counter')
        expect(counter.exists()).toBe(true)
        expect(counter.text()).toBe('4 / 100')

        await wrapper.setProps({ modelValue: 'Тестовый текст' })
        expect(counter.text()).toBe('14 / 100')
    })

    it('renders error message and adds has-error class', () => {
        const wrapper = mount(AppTextarea, {
            props: {
                modelValue: '',
                error: 'Поле обязательно для заполнения'
            }
        })

        expect(wrapper.classes()).toContain('has-error')
        const err = wrapper.find('.app-textarea-error')
        expect(err.exists()).toBe(true)
        expect(err.text()).toBe('Поле обязательно для заполнения')
    })

    it('renders hint message when no error is present', () => {
        const wrapper = mount(AppTextarea, {
            props: {
                modelValue: '',
                hint: 'Максимум 500 символов'
            }
        })

        const hint = wrapper.find('.app-textarea-hint')
        expect(hint.exists()).toBe(true)
        expect(hint.text()).toBe('Максимум 500 символов')
    })

    it('disables textarea when disabled prop is true', () => {
        const wrapper = mount(AppTextarea, {
            props: {
                modelValue: '',
                disabled: true
            }
        })

        expect(wrapper.classes()).toContain('is-disabled')
        expect(wrapper.find('textarea').attributes('disabled')).toBeDefined()
    })

    it('exposes textareaRef, focus and blur methods', () => {
        const wrapper = mount(AppTextarea, {
            props: {
                modelValue: ''
            }
        })

        expect(typeof wrapper.vm.focus).toBe('function')
        expect(typeof wrapper.vm.blur).toBe('function')
        expect(wrapper.vm.textareaRef).toBeDefined()
    })
})
