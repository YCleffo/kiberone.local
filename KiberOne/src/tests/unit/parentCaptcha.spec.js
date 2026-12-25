import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

const { openErrorModalMock } = vi.hoisted(() => ({
    openErrorModalMock: vi.fn()
}))

vi.mock('@/shared/lib/http/axios.js', async () => {
    const { createAxiosMock } = await vi.importActual('@/tests/helpers')
    return { default: createAxiosMock() }
})

vi.mock('@/shared/stores/interface/errorModalStore.js', () => ({
    useErrorModalStore: () => ({ openErrorModal: openErrorModalMock })
}))

vi.mock('@/shared/lib/composables/useFormSafety.js', () => ({
    useFormSafety: vi.fn()
}))

import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import ParentRegisterView from '@/features/parent/views/ParentRegisterView.vue'

const captchaResponse = (token = 'captcha-token-1', question = 'Сколько будет 7 + 4?') => ({
    data: {
        success: true,
        data: {
            captcha_token: token,
            question,
            expires_in: 600,
            expires_at: '2026-12-14T18:00:00+00:00'
        }
    }
})

const mountView = async () => {
    const wrapper = mount(ParentRegisterView)
    await flushPromises()
    return wrapper
}

const fillRegisterFields = async (wrapper, captchaAnswer = '11') => {
    await wrapper.find('#parent-password').setValue('Secret123!')
    await wrapper.find('#parent-confirm-password').setValue('Secret123!')
    await wrapper.find('#parent-captcha-answer').setValue(captchaAnswer)
}

describe('ParentRegisterView captcha protection', () => {
    beforeEach(() => {
        vi.clearAllMocks()
        api.get.mockResolvedValue(captchaResponse())
        api.post.mockResolvedValue({
            data: { success: true, data: { message: 'ok', parent_id: 1 } }
        })
    })

    it('loads and renders the captcha block with honeypot field', async () => {
        const wrapper = await mountView()

        expect(api.get).toHaveBeenCalledWith(apiConfig.parentCaptcha, {
            suppressErrorModal: true
        })
        expect(wrapper.find('.parent-captcha-question').text()).toBe('Сколько будет 7 + 4?')
        expect(wrapper.find('#parent-captcha-answer').exists()).toBe(true)
        expect(wrapper.find('input[name="website"]').exists()).toBe(true)
        expect(wrapper.find('input[name="website"]').attributes('tabindex')).toBe('-1')
        expect(wrapper.find('input[name="website"]').attributes('aria-hidden')).toBe('true')
        const refreshButton = wrapper
            .findAll('button')
            .find((button) => button.attributes('aria-label') === 'Обновить вопрос')
        expect(refreshButton).toBeTruthy()
    })

    it('sends captcha fields and honeypot in register payload and refreshes captcha after attempt', async () => {
        api.get
            .mockResolvedValueOnce(captchaResponse('captcha-token-1'))
            .mockResolvedValueOnce(captchaResponse('captcha-token-2', 'Сколько будет 3 + 4?'))
        api.post.mockResolvedValueOnce({
            data: { success: false, error: { message: 'Не удалось сохранить заявку' } }
        })
        const wrapper = await mountView()

        await fillRegisterFields(wrapper, ' 11 ')
        await wrapper.find('form').trigger('submit.prevent')
        await flushPromises()

        expect(api.post).toHaveBeenCalledWith(apiConfig.parentRegister, {
            first_name: '',
            last_name: '',
            email: '',
            phone: '',
            password: 'Secret123!',
            inviteCode: '',
            childNameHint: '',
            captcha_token: 'captcha-token-1',
            captcha_answer: '11',
            website: ''
        })
        expect(api.get).toHaveBeenCalledTimes(2)
        expect(openErrorModalMock).toHaveBeenCalledWith('Не удалось сохранить заявку')
        expect(wrapper.find('.parent-captcha-question').text()).toBe('Сколько будет 3 + 4?')
        expect(wrapper.find('#parent-captcha-answer').element.value).toBe('')
    })

    it('sends captcha fields in find-child payload', async () => {
        api.post.mockResolvedValueOnce({
            data: { success: true, data: { results: [] } }
        })
        const wrapper = await mountView()

        await wrapper.find('input[type="radio"][value="search"]').setValue(true)
        await wrapper.find('#parent-child-search').setValue('Иван')
        await wrapper.find('#parent-captcha-answer').setValue('11')
        const searchButton = wrapper
            .findAll('button')
            .find((button) => button.text().trim() === 'Найти')
        await searchButton.trigger('click')
        await flushPromises()

        expect(api.post).toHaveBeenCalledWith(apiConfig.parentFindChild, {
            query: 'Иван',
            captcha_token: 'captcha-token-1',
            captcha_answer: '11',
            website: ''
        })
        expect(api.get).toHaveBeenCalledTimes(2)
    })

    it('blocks submit when captcha answer is empty and shows inline error', async () => {
        const wrapper = await mountView()

        await fillRegisterFields(wrapper, '   ')
        await wrapper.find('form').trigger('submit.prevent')
        await flushPromises()

        expect(api.post).not.toHaveBeenCalled()
        expect(wrapper.text()).toContain('Введите ответ на защитный вопрос')
    })

    it('shows captcha fetch failure and allows retry', async () => {
        api.get
            .mockRejectedValueOnce(new Error('network'))
            .mockResolvedValueOnce(captchaResponse('captcha-token-retry', 'Сколько будет 2 + 2?'))
        const wrapper = await mountView()

        expect(wrapper.find('.parent-captcha-error').exists()).toBe(true)
        expect(wrapper.find('.parent-captcha-error').text()).toContain(
            'Не удалось загрузить защитный вопрос'
        )

        const retryButton = wrapper
            .findAll('button')
            .find((button) => button.text().trim() === 'Повторить')
        await retryButton.trigger('click')
        await flushPromises()

        expect(api.get).toHaveBeenCalledTimes(2)
        expect(wrapper.find('.parent-captcha-question').text()).toBe('Сколько будет 2 + 2?')
        expect(wrapper.find('.parent-captcha-error').exists()).toBe(false)
    })
})
