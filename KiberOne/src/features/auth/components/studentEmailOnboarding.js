import { isPlaceholderEmail } from '@/shared/lib/email.js'
import { getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'

export const EMAIL_ONBOARDING_STAGE = Object.freeze({
    ASK: 'ask',
    EMAIL: 'email',
    CODE: 'code',
    PASSWORD: 'password'
})

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

export const isStudentAccount = (account) => {
    if (!account || typeof account !== 'object') return false
    const actorType = String(account.actor_type || '')
        .trim()
        .toLowerCase()
    const role = String(account.role || '')
        .trim()
        .toLowerCase()
    return actorType === 'student' || role === 'student' || role === 'ученик'
}

export const isStudentEmailOnboardingEligible = (account) => {
    if (!isStudentAccount(account)) return false

    if (account.needsEmailSetup === true) return true

    return account.mustChangePassword === true && isPlaceholderEmail(account.email)
}

export const normalizeEmailInput = (value) => String(value ?? '').trim()

export const validateEmailInput = (value) => {
    const email = normalizeEmailInput(value)

    if (!email) {
        return { valid: false, email, message: 'Введите электронную почту.' }
    }

    if (!EMAIL_PATTERN.test(email)) {
        return {
            valid: false,
            email,
            message: 'Введите корректный адрес электронной почты.'
        }
    }

    return { valid: true, email, message: '' }
}

export const normalizeConfirmationCode = (value) =>
    String(value ?? '')
        .replace(/\s+/g, '')
        .slice(0, 6)

export const validateConfirmationCode = (value) => {
    const code = normalizeConfirmationCode(value)

    if (!code) {
        return { valid: false, code, message: 'Введите код из письма.' }
    }

    return { valid: true, code, message: '' }
}

const EMAIL_ERROR_FALLBACKS = {
    email_taken: 'Эта почта уже используется другим аккаунтом.',
    invalid_email: 'Введите корректный адрес электронной почты.',
    rate_limited: 'Слишком много запросов. Попробуйте отправить код позже.',
    invalid_code: 'Неверный код подтверждения.',
    code_invalid: 'Неверный код подтверждения.',
    code_expired: 'Срок действия кода истёк. Запросите новый код.'
}

export const resolveEmailApiErrorMessage = (
    err,
    fallback = 'Не удалось выполнить действие. Попробуйте ещё раз.'
) => {
    const message = getApiErrorMessage(err, '')
    if (message) return message

    const code = String(
        err?.response?.data?.error?.code || err?.response?.data?.code || ''
    ).toLowerCase()
    if (EMAIL_ERROR_FALLBACKS[code]) return EMAIL_ERROR_FALLBACKS[code]

    const status = err?.response?.status
    if (status === 429) return EMAIL_ERROR_FALLBACKS.rate_limited
    if (status === 422) return 'Проверьте введённые данные.'

    return fallback
}
