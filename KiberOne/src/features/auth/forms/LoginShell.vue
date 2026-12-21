<script setup>
import { isStudentAccount } from '@/shared/lib/roleLabels.js'
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useUserStore } from '@/features/student/public/user.js'
import { useParentStore } from '@/features/parent/public/parent.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import { getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AuthCardShell from '@/features/auth/components/AuthCardShell.vue'

const router = useRouter()
const email = ref('')
const password = ref('')
const error = ref(null)

const totpStep = ref(false)
const totpCode = ref('')
const challengeToken = ref('')
const recoveryMode = ref(false)
const totpInfo = ref('')

const userStore = useUserStore()
const parentStore = useParentStore()
const authStore = useAuthStore()

const accountTypes = ['student', 'parent', 'staff']
const storedAccountType = localStorage.getItem('lastLoginAccountType')
const loginRole = ref(accountTypes.includes(storedAccountType) ? storedAccountType : 'student')

const roleOptions = [
    { value: 'student', label: 'Ученик' },
    { value: 'parent', label: 'Родитель' },
    { value: 'staff', label: 'Учитель' }
]

const applyLoginResult = (result, isParentLogin) => {
    if (result && typeof result === 'object' && result.requiresTwoFactor) {
        totpStep.value = true
        if (result.challengeToken) {
            challengeToken.value = result.challengeToken
        }
        if (result.isError) {
            error.value =
                result.message ||
                (recoveryMode.value ? 'Неверный резервный код' : 'Неверный код подтверждения')
        } else {
            error.value = null
            totpInfo.value = result.message || ''
        }
        return false
    }

    if (!result) return false

    localStorage.setItem('lastLoginAccountType', loginRole.value)
    if (authStore.mustChangePassword) {
        router.push({ name: 'force-password-change' })
        return true
    }
    if (isParentLogin) return true

    if (isStudentAccount(userStore.user)) {
        router.push({ name: 'student-home' })
    } else {
        router.push({ name: 'home' })
    }
    return true
}

const { isLoading: isSubmitting, execute: executeLogin } = useAsyncAction(
    async () => {
        error.value = null
        if (totpStep.value) {
            const code = String(totpCode.value || '').trim()
            if (!code) {
                error.value = recoveryMode.value
                    ? 'Введите резервный код'
                    : 'Введите 6-значный код подтверждения'
                return
            }
            if (!recoveryMode.value && !/^\d{6}$/.test(code)) {
                error.value = 'Код подтверждения должен состоять из 6 цифр'
                return
            }
            const twoFactor = {
                totp_code: code,
                challenge_token: challengeToken.value || null,
                recovery: recoveryMode.value
            }
            if (loginRole.value === 'parent') {
                const result = await parentStore.login(email.value, password.value, twoFactor)
                applyLoginResult(result, true)
            } else {
                const result = await userStore.login(
                    email.value,
                    password.value,
                    loginRole.value,
                    twoFactor
                )
                applyLoginResult(result, false)
            }
            return
        }

        if (loginRole.value === 'parent') {
            const result = await parentStore.login(email.value, password.value)
            applyLoginResult(result, true)
        } else {
            const result = await userStore.login(email.value, password.value, loginRole.value)
            applyLoginResult(result, false)
        }
    },
    {
        onError: (err) => {
            error.value = getApiErrorMessage(err, 'Не удалось войти. Попробуйте ещё раз.')
        }
    }
)

const handleLogin = async () => {
    if (isSubmitting.value) return
    await executeLogin()
}

const toggleRecoveryMode = () => {
    recoveryMode.value = !recoveryMode.value
    totpCode.value = ''
    error.value = null
}

const cancelTotp = () => {
    totpStep.value = false
    totpCode.value = ''
    challengeToken.value = ''
    recoveryMode.value = false
    totpInfo.value = ''
    error.value = null
}
</script>
<template>
    <AuthCardShell
        :title="totpStep ? 'Подтверждение входа' : 'Вход в дневник'"
        :description="
            totpStep
                ? totpInfo ||
                  'Введите 6-значный код из приложения-аутентификатора или резервный код.'
                : ''
        "
        :error="error || ''"
        @submit="handleLogin"
    >
        <template v-if="!totpStep">
            <AppTabs
                v-model="loginRole"
                :items="roleOptions"
                variant="pills"
                class="login-role-tabs"
                aria-label="Тип аккаунта"
                :disabled="isSubmitting"
            />

            <div class="f fdc g12">
                <AppInput
                    id="login-email"
                    v-model="email"
                    type="email"
                    name="email"
                    autocomplete="username"
                    label="Эл. почта"
                    placeholder="mail@example.com"
                    required
                    :disabled="isSubmitting"
                />
                <AppInput
                    id="login-password"
                    v-model="password"
                    type="password"
                    name="password"
                    autocomplete="current-password"
                    label="Пароль"
                    placeholder="********"
                    required
                    :disabled="isSubmitting"
                />
            </div>
        </template>

        <template v-else>
            <p class="login-totp-account">
                Аккаунт: <strong>{{ email }}</strong>
            </p>
            <div class="f fdc g12">
                <AppInput
                    id="login-totp-code"
                    v-model="totpCode"
                    type="text"
                    name="totp_code"
                    :label="recoveryMode ? 'Резервный код' : 'Код подтверждения'"
                    :placeholder="recoveryMode ? 'Введите резервный код' : '000000'"
                    :inputmode="recoveryMode ? 'text' : 'numeric'"
                    autocomplete="one-time-code"
                    :maxlength="recoveryMode ? 64 : 6"
                    required
                    :disabled="isSubmitting"
                />
                <AppButton
                    type="button"
                    variant="ghost"
                    size="sm"
                    :disabled="isSubmitting"
                    @click="toggleRecoveryMode"
                >
                    {{
                        recoveryMode
                            ? 'Использовать код из приложения'
                            : 'Использовать резервный код'
                    }}
                </AppButton>
            </div>
        </template>

        <template #actions>
            <template v-if="!totpStep">
                <AppButton type="submit" variant="primary" size="lg" block :loading="isSubmitting"
                    >Войти</AppButton
                >
                <AppButton :to="{ name: 'restore-password' }" variant="ghost" size="sm"
                    >Забыли пароль?</AppButton
                >
            </template>
            <template v-else>
                <AppButton type="submit" variant="primary" size="lg" block :loading="isSubmitting">
                    Подтвердить вход
                </AppButton>
                <AppButton
                    type="button"
                    variant="ghost"
                    size="sm"
                    :disabled="isSubmitting"
                    @click="cancelTotp"
                >
                    Назад
                </AppButton>
            </template>
        </template>
    </AuthCardShell>
</template>

<style scoped>
.login-role-tabs {
    display: flex;
    width: 100%;
}

.login-role-tabs :deep(.app-tabs__item) {
    flex: 1;
    padding-inline: var(--padding-6);
    letter-spacing: 0;
}

@media (max-width: 420px) {
    .login-role-tabs :deep(.app-tabs__item) {
        font-size: var(--font-size-11);
    }
}

.login-totp-account {
    margin: 0;
    color: var(--text-secondary);
    font-size: var(--font-size-14);
    overflow-wrap: anywhere;
}
</style>
