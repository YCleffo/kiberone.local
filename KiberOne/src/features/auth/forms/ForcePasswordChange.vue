<script setup>
import { resolvePasswordEndpoint, changeAccountPassword, confirmStudentEmail, sendEmailConfirmationCode } from '@/app/services/accountApi.js'
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import AuthCardShell from '@/features/auth/components/AuthCardShell.vue'
import PasswordConfirmFields from '@/features/auth/components/PasswordConfirmFields.vue'
import AppEmailCodeInput from '@/shared/ui/forms/fields/AppEmailCodeInput.vue'
import { useEmailCodeResend } from '@/shared/lib/composables/useEmailCodeResend.js'
import {
    EMAIL_ONBOARDING_STAGE,
    isStudentEmailOnboardingEligible,
    resolveEmailApiErrorMessage,
    validateConfirmationCode,
    validateEmailInput
} from '@/features/auth/components/studentEmailOnboarding.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'

const router = useRouter()
const authStore = useAuthStore()

const stage = ref(
    isStudentEmailOnboardingEligible(authStore.account)
        ? EMAIL_ONBOARDING_STAGE.ASK
        : EMAIL_ONBOARDING_STAGE.PASSWORD
)

const oldPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const error = ref('')
const success = ref('')

const emailInput = ref('')
const confirmedEmail = ref('')
const codeInput = ref('')
const emailFieldError = ref('')
const codeFieldError = ref('')
const emailSkipNote = ref(false)

const isSending = ref(false)
const isConfirming = ref(false)

const accountType = computed(() => authStore.account?.actor_type || null)
const displayName = computed(() => {
    const first_name = authStore.account?.first_name || ''
    const last_name = authStore.account?.last_name || ''
    return `${first_name} ${last_name}`.trim() || 'KiberOne'
})
const passwordsMismatch = computed(
    () =>
        newPassword.value.length > 0 &&
        confirmPassword.value.length > 0 &&
        newPassword.value !== confirmPassword.value
)
const currentPasswordError = computed(() =>
    error.value && !passwordsMismatch.value && /парол/i.test(error.value) ? error.value : ''
)

const cardTitle = computed(() => {
    if (stage.value === EMAIL_ONBOARDING_STAGE.ASK) return 'Добавьте электронную почту'
    if (stage.value === EMAIL_ONBOARDING_STAGE.EMAIL) return 'Введите электронную почту'
    if (stage.value === EMAIL_ONBOARDING_STAGE.CODE) return 'Подтвердите электронную почту'
    return 'Смените временный пароль'
})

const cardDescription = computed(() => {
    if (stage.value === EMAIL_ONBOARDING_STAGE.ASK) {
        return 'Есть ли у вас электронная почта и хотите ли вы её указать? Это необязательно.'
    }
    if (stage.value === EMAIL_ONBOARDING_STAGE.EMAIL) {
        return 'Укажите электронную почту — мы отправим на неё код подтверждения.'
    }
    if (stage.value === EMAIL_ONBOARDING_STAGE.CODE) {
        return confirmedEmail.value
            ? `Введите код из письма, отправленного на ${confirmedEmail.value}.`
            : 'Введите код из письма.'
    }
    return `${displayName.value}, для продолжения работы задайте новый постоянный пароль.`
})

const passwordEndpoint = computed(() => resolvePasswordEndpoint(accountType.value))

const homeRouteName = computed(() => {
    if (accountType.value === 'parent') return 'parent-home'
    if (accountType.value === 'student') return 'student-home'
    return 'home'
})

const clearMessages = () => {
    error.value = ''
    success.value = ''
}

const startEmailStage = () => {
    clearMessages()
    emailFieldError.value = ''
    codeFieldError.value = ''
    emailSkipNote.value = false
    stage.value = EMAIL_ONBOARDING_STAGE.EMAIL
}

const goToAskStage = () => {
    clearMessages()
    emailFieldError.value = ''
    codeFieldError.value = ''
    stage.value = EMAIL_ONBOARDING_STAGE.ASK
}

const skipEmailSetup = () => {
    if (isSending.value || isConfirming.value || isResending.value) return
    clearMessages()
    emailFieldError.value = ''
    codeFieldError.value = ''
    emailSkipNote.value = true
    stage.value = EMAIL_ONBOARDING_STAGE.PASSWORD
}

async function performResendEmailCode() {
    if (isConfirming.value) return false
    if (!confirmedEmail.value) {
        stage.value = EMAIL_ONBOARDING_STAGE.EMAIL
        return false
    }
    try {
        await sendEmailConfirmationCode({ newEmail: confirmedEmail.value },
            { suppressErrorModal: true, skipUnauthorizedLogout: true }
        )
        success.value = `Код подтверждения повторно отправлен на ${confirmedEmail.value}.`
        useToastStore().addToast({ message: 'Код подтверждения отправлен повторно' })
        return true
    } catch (err) {
        error.value = resolveEmailApiErrorMessage(
            err,
            'Не удалось отправить код. Попробуйте ещё раз.'
        )
        return false
    }
}

const {
    remainingSeconds: resendRemainingSeconds,
    isResending,
    formattedRemaining: resendFormattedRemaining,
    startCooldown: startEmailCodeCooldown,
    resetCooldown: resetEmailCodeCooldown,
    resend: resendEmailCodeRequest
} = useEmailCodeResend({ onResend: performResendEmailCode })

const resendEmailCode = async () => {
    if (isConfirming.value || isResending.value) return
    clearMessages()
    codeFieldError.value = ''
    await resendEmailCodeRequest()
}

const sendEmailCode = async () => {
    if (isSending.value) return
    clearMessages()
    emailFieldError.value = ''

    const validation = validateEmailInput(emailInput.value)
    if (!validation.valid) {
        emailFieldError.value = validation.message
        return
    }

    isSending.value = true
    try {
        await sendEmailConfirmationCode({ newEmail: validation.email },
            { suppressErrorModal: true, skipUnauthorizedLogout: true }
        )
        emailInput.value = validation.email
        confirmedEmail.value = validation.email
        codeInput.value = ''
        codeFieldError.value = ''
        stage.value = EMAIL_ONBOARDING_STAGE.CODE
        startEmailCodeCooldown()
        success.value = `Код подтверждения отправлен на ${validation.email}.`
        useToastStore().addToast({ message: 'Код подтверждения отправлен' })
    } catch (err) {
        error.value = resolveEmailApiErrorMessage(
            err,
            'Не удалось отправить код. Попробуйте ещё раз.'
        )
    } finally {
        isSending.value = false
    }
}

const applyConfirmedEmail = async (email) => {
    const accountPatch = { email, emailIsPlaceholder: false, needsEmailSetup: false }

    if (typeof authStore.patchAccount === 'function') {
        authStore.patchAccount(accountPatch)
    }

    if (typeof authStore.validateStoredSession !== 'function') return

    const snapshot = {
        account: authStore.account ? { ...authStore.account } : null,
        token: authStore.token,
        children: Array.isArray(authStore.children) ? [...authStore.children] : [],
        selectedChildId: authStore.selectedChildId
    }

    try {
        await authStore.validateStoredSession({ force: true })
    } catch {
        // Session refresh is best-effort; keep the locally patched account if it fails.
    }

    if (!authStore.account && snapshot.account && typeof authStore.setSession === 'function') {
        authStore.setSession({ ...snapshot, validated: true })
    }
}

const confirmEmailCode = async () => {
    if (isConfirming.value) return
    clearMessages()
    codeFieldError.value = ''

    const validation = validateConfirmationCode(codeInput.value)
    if (!validation.valid) {
        codeFieldError.value = validation.message
        return
    }

    if (!confirmedEmail.value) {
        stage.value = EMAIL_ONBOARDING_STAGE.EMAIL
        error.value = 'Введите электронную почту и запросите новый код.'
        return
    }

    isConfirming.value = true
    try {
        await confirmStudentEmail({ newEmail: confirmedEmail.value, confirmCode: validation.code },
            { suppressErrorModal: true, skipUnauthorizedLogout: true }
        )
        await applyConfirmedEmail(confirmedEmail.value)
        codeInput.value = ''
        emailSkipNote.value = false
        stage.value = EMAIL_ONBOARDING_STAGE.PASSWORD
        clearMessages()
        success.value = 'Email подтверждён. Теперь смените временный пароль.'
        useToastStore().addToast({ message: 'Электронная почта подтверждена' })
    } catch (err) {
        error.value = resolveEmailApiErrorMessage(
            err,
            'Не удалось подтвердить почту. Попробуйте ещё раз.'
        )
    } finally {
        isConfirming.value = false
    }
}

const changeEmail = () => {
    if (isResending.value || isConfirming.value) return
    clearMessages()
    codeFieldError.value = ''
    codeInput.value = ''
    resetEmailCodeCooldown()
    emailInput.value = confirmedEmail.value || emailInput.value
    stage.value = EMAIL_ONBOARDING_STAGE.EMAIL
}

const { isLoading: isSubmitting, execute: executeSubmit } = useAsyncAction(
    async () => {
        await changeAccountPassword(
            passwordEndpoint.value,
            {
                oldPassword: oldPassword.value,
                newPassword: newPassword.value,
                confirmPassword: confirmPassword.value
            },
            { skipUnauthorizedLogout: true }
        )

        success.value = 'Пароль обновлен.'
        useToastStore().addToast({ message: 'Пароль обновлён' })
        oldPassword.value = ''
        newPassword.value = ''
        confirmPassword.value = ''
        await authStore.validateStoredSession({ force: true })
        await router.replace({ name: homeRouteName.value })
    },
    {
        onError: (err) => {
            error.value =
                err?._normalizedMessage ||
                err?.response?.data?.error?.message ||
                err?.response?.data?.message ||
                'Не удалось сменить пароль.'
        }
    }
)

const submitPassword = async () => {
    if (isSubmitting.value) return
    error.value = ''
    success.value = ''

    if (!passwordEndpoint.value) {
        error.value = 'Не удалось определить тип аккаунта. Войдите заново.'
        return
    }

    if (passwordsMismatch.value) {
        error.value = 'Пароли не совпадают.'
        return
    }

    await executeSubmit()
}

const handleSubmit = async () => {
    if (stage.value === EMAIL_ONBOARDING_STAGE.EMAIL) {
        await sendEmailCode()
        return
    }
    if (stage.value === EMAIL_ONBOARDING_STAGE.CODE) {
        await confirmEmailCode()
        return
    }
    if (stage.value === EMAIL_ONBOARDING_STAGE.PASSWORD) {
        await submitPassword()
    }
}

const logout = () => {
    authStore.logout({ silent: false })
}
</script>

<template>
    <AuthCardShell
        :title="cardTitle"
        :description="cardDescription"
        :error="error"
        :success="success"
        :mismatch="stage === 'password' && passwordsMismatch"
        @submit="handleSubmit"
    >
        <template v-if="stage === 'ask'">
            <p class="restore-message onboarding-note" role="status">
                Если у вас есть электронная почта, укажите её — мы отправим код подтверждения. Шаг
                можно пропустить и добавить почту позже в профиле.
            </p>
        </template>

        <template v-else-if="stage === 'email'">
            <AppInput
                id="onboarding-email-input"
                v-model="emailInput"
                type="email"
                name="newEmail"
                label="Электронная почта"
                placeholder="student@example.com"
                autocomplete="email"
                required
                :disabled="isSending"
                :error="emailFieldError"
                class="restore-field"
            />
        </template>

        <template v-else-if="stage === 'code'">
            <p class="onboarding-target">
                Почта: <strong>{{ confirmedEmail }}</strong>
            </p>
            <AppEmailCodeInput
                id="onboarding-email-code"
                v-model="codeInput"
                name="confirmCode"
                label="Код из письма"
                autocomplete="one-time-code"
                :disabled="isConfirming || isResending"
                :error="codeFieldError"
                class="restore-field"
            />
            <div class="email-code-resend f fjcc">
                <p v-if="resendRemainingSeconds > 0" class="email-code-resend__timer">
                    Прислать код повторно можно через {{ resendFormattedRemaining }}
                </p>
                <AppButton
                    v-else
                    id="onboarding-email-resend"
                    type="button"
                    class="email-code-resend__button"
                    :disabled="isResending || isConfirming"
                    @click="resendEmailCode"
                >
                    {{ isResending ? 'Отправляем...' : 'Прислать код повторно' }}
                </AppButton>
            </div>
        </template>

        <template v-else>
            <p v-if="emailSkipNote" class="restore-message onboarding-note" role="status">
                Вы пропустили добавление почты. Её можно указать позже в профиле.
            </p>

            <AppInput
                id="force-current-password"
                v-model="oldPassword"
                type="password"
                name="oldPassword"
                label="Текущий временный пароль"
                placeholder="********"
                autocomplete="current-password"
                required
                :error="currentPasswordError"
                class="restore-field"
            />

            <PasswordConfirmFields
                v-model:new-password="newPassword"
                v-model:confirm-password="confirmPassword"
                new-password-id="force-new-password"
                confirm-password-id="force-confirm-password"
                new-password-name="newPassword"
                confirm-password-name="confirmPassword"
                :confirm-password-error="passwordsMismatch ? 'Пароли не совпадают.' : ''"
            />
        </template>

        <template #actions>
            <template v-if="stage === 'ask'">
                <AppButton
                    id="onboarding-email-yes"
                    type="button"
                    variant="primary"
                    size="lg"
                    class="w-100"
                    @click="startEmailStage"
                >
                    Да, указать почту
                </AppButton>
                <AppButton
                    id="onboarding-email-skip"
                    type="button"
                    variant="secondary"
                    size="lg"
                    class="f-s-14 w-100"
                    @click="skipEmailSetup"
                >
                    Нет, пропустить
                </AppButton>
            </template>

            <template v-else-if="stage === 'email'">
                <AppButton
                    id="onboarding-email-send"
                    type="submit"
                    variant="primary"
                    size="lg"
                    class="w-100"
                    :loading="isSending"
                    :disabled="isSending"
                >
                    Отправить код
                </AppButton>
                <AppButton
                    id="onboarding-email-back"
                    type="button"
                    variant="secondary"
                    size="lg"
                    class="f-s-14 w-100"
                    :disabled="isSending"
                    @click="goToAskStage"
                >
                    Назад
                </AppButton>
                <AppButton
                    id="onboarding-email-skip-email"
                    type="button"
                    variant="ghost"
                    size="lg"
                    class="f-s-14 w-100"
                    :disabled="isSending"
                    @click="skipEmailSetup"
                >
                    Пропустить
                </AppButton>
            </template>

            <template v-else-if="stage === 'code'">
                <AppButton
                    id="onboarding-email-confirm"
                    type="submit"
                    variant="primary"
                    size="lg"
                    class="w-100"
                    :loading="isConfirming"
                    :disabled="isConfirming || isResending"
                >
                    Подтвердить email
                </AppButton>
                <AppButton
                    id="onboarding-email-change"
                    type="button"
                    variant="ghost"
                    size="lg"
                    class="f-s-14 w-100"
                    :disabled="isResending || isConfirming"
                    @click="changeEmail"
                >
                    Изменить почту
                </AppButton>
            </template>

            <template v-else>
                <AppButton
                    type="submit"
                    variant="primary"
                    size="lg"
                    class="w-100"
                    :disabled="passwordsMismatch"
                    :loading="isSubmitting"
                >
                    Сменить пароль
                </AppButton>
                <AppButton
                    variant="danger"
                    size="lg"
                    class="f-s-14 w-100"
                    :disabled="isSubmitting"
                    @click="logout"
                >
                    Выйти
                </AppButton>
            </template>
        </template>
    </AuthCardShell>
</template>

<style scoped>
.onboarding-note {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    color: var(--text-secondary);
    background-color: var(--surface-primary);
}

.onboarding-target {
    color: var(--text-secondary);
}

.email-code-resend {
    width: 100%;
    min-height: 24px;
    text-align: center;
}

.email-code-resend__timer {
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    line-height: 1.4;
}

.email-code-resend__button {
    border: none;
    padding: 0;
    background: var(--transparent);
    color: var(--interactive-color);
    font-family: inherit;
    font-size: var(--font-size-13);
    font-weight: 600;
    line-height: 1.4;
    cursor: pointer;
    text-decoration: underline;
    text-underline-offset: 3px;
}

.email-code-resend__button:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}
</style>
