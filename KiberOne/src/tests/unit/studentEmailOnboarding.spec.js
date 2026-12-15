import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ForcePasswordChange from '@/features/auth/forms/ForcePasswordChange.vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import { createStorageMock } from '@/tests/helpers'
import {
    isStudentEmailOnboardingEligible,
    normalizeConfirmationCode,
    resolveEmailApiErrorMessage,
    validateConfirmationCode,
    validateEmailInput
} from '@/features/auth/components/studentEmailOnboarding.js'
import { isPlaceholderEmail } from '@/shared/lib/email.js'

const { postMock, getMock, replaceMock } = vi.hoisted(() => ({
    postMock: vi.fn(),
    getMock: vi.fn(),
    replaceMock: vi.fn()
}))

vi.mock('@/shared/lib/http/axios.js', () => ({
    default: {
        post: postMock,
        get: getMock
    }
}))

vi.mock('vue-router', () => ({
    useRouter: () => ({ replace: replaceMock })
}))

vi.mock('@/app/router', () => ({
    default: {
        replace: vi.fn(),
        push: vi.fn()
    }
}))

const studentAccount = (overrides = {}) => ({
    id: 101,
    first_name: 'Иван',
    last_name: 'Иванов',
    role: 'Ученик',
    actor_type: 'student',
    email: 'student-101@kiberone.local',
    mustChangePassword: true,
    emailIsPlaceholder: true,
    needsEmailSetup: true,
    ...overrides
})

const mountPage = (account) => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const authStore = useAuthStore()
    authStore.setSession({
        account,
        token: 'test-token',
        validated: true
    })

    const wrapper = mount(ForcePasswordChange, {
        global: {
            plugins: [pinia]
        }
    })

    return { wrapper, authStore }
}

describe('student email onboarding helpers', () => {
    it('detects placeholder emails', () => {
        expect(isPlaceholderEmail('student-101@kiberone.local')).toBe(true)
        expect(isPlaceholderEmail('student@example.com')).toBe(false)
    })

    it('is eligible only for students with placeholder email or needsEmailSetup flag', () => {
        expect(isStudentEmailOnboardingEligible(studentAccount())).toBe(true)
        expect(
            isStudentEmailOnboardingEligible(
                studentAccount({
                    needsEmailSetup: true,
                    mustChangePassword: false,
                    email: 'student@example.com'
                })
            )
        ).toBe(true)
        expect(
            isStudentEmailOnboardingEligible(
                studentAccount({
                    needsEmailSetup: false,
                    mustChangePassword: true,
                    email: 'student@example.com'
                })
            )
        ).toBe(false)
        expect(
            isStudentEmailOnboardingEligible(
                studentAccount({
                    needsEmailSetup: false,
                    mustChangePassword: false
                })
            )
        ).toBe(false)
        expect(
            isStudentEmailOnboardingEligible({
                actor_type: 'parent',
                role: 'parent',
                needsEmailSetup: true
            })
        ).toBe(false)
        expect(
            isStudentEmailOnboardingEligible({
                actor_type: 'staff',
                role: 'Учитель',
                needsEmailSetup: true
            })
        ).toBe(false)
        expect(
            isStudentEmailOnboardingEligible({
                role: 'Ученик',
                email: 'student-7@kiberone.local',
                mustChangePassword: true
            })
        ).toBe(true)
    })

    it('validates email and confirmation code inputs', () => {
        expect(validateEmailInput('')).toMatchObject({ valid: false })
        expect(validateEmailInput('not-an-email')).toMatchObject({ valid: false })
        expect(validateEmailInput('  student@example.com  ')).toEqual({
            valid: true,
            email: 'student@example.com',
            message: ''
        })

        expect(validateConfirmationCode('')).toMatchObject({ valid: false })
        expect(validateConfirmationCode(' 123 456 ')).toEqual({
            valid: true,
            code: '123456',
            message: ''
        })
        expect(normalizeConfirmationCode('123456789')).toBe('123456')
    })

    it('resolves API error messages', () => {
        expect(
            resolveEmailApiErrorMessage({
                response: { status: 422, data: { error: { message: 'Почта уже занята' } } }
            })
        ).toBe('Почта уже занята')
        expect(
            resolveEmailApiErrorMessage({
                response: { status: 422, data: { error: { code: 'email_taken' } } }
            })
        ).toBe('Эта почта уже используется другим аккаунтом.')
        expect(resolveEmailApiErrorMessage({ response: { status: 429 } })).toContain(
            'Слишком много'
        )
    })
})

describe('ForcePasswordChange student onboarding', () => {
    beforeEach(() => {
        vi.clearAllMocks()
        Object.defineProperty(globalThis, 'localStorage', {
            value: createStorageMock(),
            configurable: true
        })
        Object.defineProperty(globalThis, 'sessionStorage', {
            value: createStorageMock(),
            configurable: true
        })
    })

    it('shows the existing password form immediately for non-eligible accounts', () => {
        const { wrapper } = mountPage(
            studentAccount({
                email: 'student@example.com',
                emailIsPlaceholder: false,
                needsEmailSetup: false
            })
        )

        expect(wrapper.find('#onboarding-email-yes').exists()).toBe(false)
        expect(wrapper.find('#force-current-password').exists()).toBe(true)
        expect(wrapper.find('#force-new-password').exists()).toBe(true)
        expect(wrapper.find('#force-confirm-password').exists()).toBe(true)
        expect(wrapper.text()).toContain('Смените временный пароль')
    })

    it('shows the ask step for eligible students and lets them skip to password', async () => {
        const { wrapper } = mountPage(studentAccount())

        expect(wrapper.find('#onboarding-email-yes').text()).toContain('Да, указать почту')
        expect(wrapper.find('#onboarding-email-skip').text()).toContain('Нет, пропустить')
        expect(wrapper.find('#force-current-password').exists()).toBe(false)

        await wrapper.find('#onboarding-email-skip').trigger('click')

        expect(wrapper.find('#force-current-password').exists()).toBe(true)
        expect(wrapper.text()).toContain('позже в профиле')
        expect(postMock).not.toHaveBeenCalled()
    })

    it('validates email, sends code, confirms code and switches to password step', async () => {
        postMock.mockResolvedValueOnce({ data: { success: true } })
        postMock.mockResolvedValueOnce({ data: { success: true } })
        getMock.mockImplementation(() =>
            Promise.resolve({
                data: {
                    data: {
                        account: studentAccount({
                            email: 'new.student@example.com',
                            emailIsPlaceholder: false,
                            needsEmailSetup: false
                        }),
                        token: 'test-token'
                    }
                }
            })
        )

        const { wrapper, authStore } = mountPage(studentAccount())
        await wrapper.find('#onboarding-email-yes').trigger('click')

        const emailInput = wrapper.find('#onboarding-email-input')
        expect(emailInput.exists()).toBe(true)
        expect(emailInput.attributes('type')).toBe('email')
        expect(wrapper.find('#onboarding-email-send').text()).toContain('Отправить код')

        await emailInput.setValue('invalid')
        await wrapper.find('form.restore-card').trigger('submit')
        expect(wrapper.find('#onboarding-email-input-error').text()).toContain('корректный')
        expect(postMock).not.toHaveBeenCalled()

        await emailInput.setValue('  new.student@example.com  ')
        await wrapper.find('form.restore-card').trigger('submit')
        await flushPromises()

        expect(postMock).toHaveBeenNthCalledWith(
            1,
            expect.stringContaining('/students/me/email-confirmation'),
            { newEmail: 'new.student@example.com' },
            expect.objectContaining({ suppressErrorModal: true, skipUnauthorizedLogout: true })
        )
        expect(wrapper.find('#onboarding-email-code').exists()).toBe(true)
        expect(wrapper.text()).toContain('new.student@example.com')

        await wrapper.find('#onboarding-email-code').setValue('123456')
        await wrapper.find('form.restore-card').trigger('submit')

        await vi.waitFor(() => {
            expect(wrapper.find('#force-current-password').exists()).toBe(true)
        })
        await flushPromises()

        expect(postMock).toHaveBeenNthCalledWith(
            2,
            expect.stringContaining('/students/me/email'),
            { newEmail: 'new.student@example.com', confirmCode: '123456' },
            expect.objectContaining({ suppressErrorModal: true, skipUnauthorizedLogout: true })
        )
        expect(wrapper.find('#force-current-password').exists()).toBe(true)
        expect(wrapper.text()).toContain('Email подтверждён. Теперь смените временный пароль.')
        expect(authStore.account.email).toBe('new.student@example.com')
        expect(authStore.account.needsEmailSetup).toBe(false)
        expect(authStore.account.emailIsPlaceholder).toBe(false)
    })

    it('keeps the code step and shows inline error when confirmation fails', async () => {
        postMock.mockResolvedValueOnce({ data: { success: true } })
        postMock.mockRejectedValueOnce({
            response: {
                status: 422,
                data: { success: false, error: { code: 'invalid_code', message: 'Неверный код' } }
            }
        })

        const { wrapper } = mountPage(studentAccount())
        await wrapper.find('#onboarding-email-yes').trigger('click')
        await wrapper.find('#onboarding-email-input').setValue('new.student@example.com')
        await wrapper.find('form.restore-card').trigger('submit')
        await flushPromises()

        await wrapper.find('#onboarding-email-code').setValue('000000')
        await wrapper.find('form.restore-card').trigger('submit')
        await flushPromises()

        const alert = wrapper.find('[role="alert"]')
        expect(alert.exists()).toBe(true)
        expect(alert.text()).toContain('Неверный код')
        expect(wrapper.find('#onboarding-email-code').exists()).toBe(true)
        expect(wrapper.find('#force-current-password').exists()).toBe(false)
    })

    it('allows changing email and resending code', async () => {
        vi.useFakeTimers()
        postMock.mockResolvedValueOnce({ data: { success: true } })
        postMock.mockResolvedValueOnce({ data: { success: true } })

        const { wrapper } = mountPage(studentAccount())
        await wrapper.find('#onboarding-email-yes').trigger('click')
        await wrapper.find('#onboarding-email-input').setValue('new.student@example.com')
        await wrapper.find('form.restore-card').trigger('submit')
        await flushPromises()

        expect(wrapper.find('#onboarding-email-resend').exists()).toBe(false)
        expect(wrapper.text()).toContain('Прислать код повторно можно через')

        vi.advanceTimersByTime(60000)
        await wrapper.vm.$nextTick()
        expect(wrapper.find('#onboarding-email-resend').exists()).toBe(true)
        await wrapper.find('#onboarding-email-resend').trigger('click')
        await flushPromises()
        vi.useRealTimers()
        expect(postMock).toHaveBeenNthCalledWith(
            2,
            expect.stringContaining('/students/me/email-confirmation'),
            { newEmail: 'new.student@example.com' },
            expect.objectContaining({ suppressErrorModal: true })
        )
        expect(wrapper.text()).toContain('повторно отправлен')

        await wrapper.find('#onboarding-email-change').trigger('click')
        expect(wrapper.find('#onboarding-email-input').element.value).toBe(
            'new.student@example.com'
        )
    })

    it('returns to ask stage from email stage', async () => {
        const { wrapper } = mountPage(studentAccount())
        await wrapper.find('#onboarding-email-yes').trigger('click')
        expect(wrapper.find('#onboarding-email-input').exists()).toBe(true)

        await wrapper.find('#onboarding-email-back').trigger('click')
        expect(wrapper.find('#onboarding-email-yes').exists()).toBe(true)
    })
})
