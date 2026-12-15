import { describe, expect, it } from 'vitest'
import { nextTick } from 'vue'
import { mount } from '@vue/test-utils'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'

describe('form field accessibility attributes', () => {
    it('links AppInput error and hint messages via aria-describedby', async () => {
        const errorWrapper = mount(AppInput, {
            props: {
                id: 'login-email',
                label: 'Эл. почта',
                modelValue: '',
                error: 'Введите почту'
            }
        })

        const errorInput = errorWrapper.find('input')
        expect(errorInput.attributes('aria-invalid')).toBe('true')
        const errorId = errorInput.attributes('aria-describedby')
        expect(errorId).toBe('login-email-error')
        expect(errorWrapper.find(`#${errorId}`).text()).toBe('Введите почту')

        await errorWrapper.setProps({ error: '', hint: 'Используйте рабочую почту' })
        const hintInput = errorWrapper.find('input')
        expect(hintInput.attributes('aria-invalid')).toBeUndefined()
        const hintId = hintInput.attributes('aria-describedby')
        expect(hintId).toBe('login-email-hint')
        expect(errorWrapper.find(`#${hintId}`).text()).toBe('Используйте рабочую почту')
    })

    it('syncs autofilled AppInput value from the DOM and hides the floating placeholder', async () => {
        const wrapper = mount(AppInput, {
            props: {
                id: 'login-email',
                label: 'Эл. почта',
                modelValue: '',
                'onUpdate:modelValue': (value) => wrapper.setProps({ modelValue: value })
            }
        })

        const input = wrapper.find('input')
        input.element.value = 'ura.nikogosuan@gmail.com'
        await input.trigger('animationstart')
        await input.trigger('change')
        await nextTick()

        expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual([
            'ura.nikogosuan@gmail.com'
        ])
        expect(wrapper.find('.app-input-field').classes()).toContain('has-value')
    })

    it('links AppTextarea error via aria-invalid and aria-describedby', () => {
        const wrapper = mount(AppTextarea, {
            props: {
                id: 'task-description',
                modelValue: '',
                error: 'Описание обязательно'
            }
        })

        const textarea = wrapper.find('textarea')
        expect(textarea.attributes('aria-invalid')).toBe('true')
        expect(textarea.attributes('aria-describedby')).toBe('task-description-error')
        expect(wrapper.find('#task-description-error').text()).toBe('Описание обязательно')
    })

    it('links AppSelect combobox error via aria-invalid and aria-describedby', () => {
        const wrapper = mount(AppSelect, {
            props: {
                id: 'student-group',
                modelValue: '',
                options: [{ value: '1', label: 'Группа 1' }],
                error: 'Выберите группу'
            }
        })

        const trigger = wrapper.find('#student-group')
        expect(trigger.attributes('aria-invalid')).toBe('true')
        expect(trigger.attributes('aria-describedby')).toBe('student-group-error')
        expect(wrapper.find('#student-group-error').text()).toBe('Выберите группу')
    })
})
