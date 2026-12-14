import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AuthCardShell from '@/features/auth/components/AuthCardShell.vue'
import PasswordConfirmFields from '@/features/auth/components/PasswordConfirmFields.vue'

describe('AuthCardShell.vue', () => {
    it('renders kicker, title, description and messages', () => {
        const wrapper = mount(AuthCardShell, {
            props: {
                kicker: 'Вход в систему',
                title: 'Смена пароля',
                description: 'Введите новый пароль',
                mismatch: true,
                mismatchText: 'Пароли не сходятся',
                error: 'Ошибка сервера'
            },
            slots: {
                default: '<input class="custom-field" />',
                actions: '<button class="action-btn">Сохранить</button>'
            }
        })

        expect(wrapper.find('.restore-kicker').text()).toBe('Вход в систему')
        expect(wrapper.find('h2').text()).toBe('Смена пароля')
        expect(wrapper.find('.restore-heading p').text()).toBe('Введите новый пароль')
        expect(wrapper.find('.custom-field').exists()).toBe(true)
        expect(wrapper.find('.action-btn').text()).toBe('Сохранить')

        const messages = wrapper.findAll('.restore-message')
        expect(messages.length).toBe(2)
        expect(messages[0].text()).toBe('Пароли не сходятся')
        expect(messages[1].text()).toBe('Ошибка сервера')
    })

    it('emits submit event when form is submitted', async () => {
        const wrapper = mount(AuthCardShell, {
            props: {
                title: 'Восстановление'
            }
        })

        await wrapper.find('form.restore-card').trigger('submit')
        expect(wrapper.emitted('submit')).toBeTruthy()
    })
})

describe('PasswordConfirmFields.vue', () => {
    it('renders new and confirm password fields with labels and values', () => {
        const wrapper = mount(PasswordConfirmFields, {
            props: {
                newPassword: 'Secret123',
                confirmPassword: 'Secret456'
            }
        })

        const inputs = wrapper.findAll('input[type="password"]')
        expect(inputs.length).toBe(2)
        expect(inputs[0].element.value).toBe('Secret123')
        expect(inputs[1].element.value).toBe('Secret456')

        const labels = wrapper.findAll('.restore-field span')
        expect(labels[0].text()).toBe('Новый пароль')
        expect(labels[1].text()).toBe('Повторите новый пароль')
    })

    it('emits update:newPassword and update:confirmPassword on input', async () => {
        const wrapper = mount(PasswordConfirmFields, {
            props: {
                newPassword: '',
                confirmPassword: ''
            }
        })

        const inputs = wrapper.findAll('input[type="password"]')
        await inputs[0].setValue('myNewPass')
        expect(wrapper.emitted('update:newPassword')).toBeTruthy()
        expect(wrapper.emitted('update:newPassword')[0]).toEqual(['myNewPass'])

        await inputs[1].setValue('myNewPass')
        expect(wrapper.emitted('update:confirmPassword')).toBeTruthy()
        expect(wrapper.emitted('update:confirmPassword')[0]).toEqual(['myNewPass'])
    })
})
