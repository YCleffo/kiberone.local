<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useUserStore } from '@/features/student/public/user.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import AuthCardShell from '@/features/auth/components/AuthCardShell.vue'
import AppRadioGroup from '@/shared/ui/forms/choices/AppRadioGroup.vue'
import PasswordConfirmFields from '@/features/auth/components/PasswordConfirmFields.vue'

const router = useRouter()
const route = useRoute()
const userStore = useUserStore()

const email = ref('')
const accountType = ref(String(route.query.account_type || 'auto'))
const newPassword = ref('')
const confirmPassword = ref('')
const error = ref('')
const success = ref('')

const resetToken = computed(() => String(route.query.token || ''))
const isResetMode = computed(() => resetToken.value.length > 0)
const passwordsMismatch = computed(
    () =>
        isResetMode.value &&
        newPassword.value.length > 0 &&
        confirmPassword.value.length > 0 &&
        newPassword.value !== confirmPassword.value
)

const accountOptions = [
    { value: 'auto', label: 'Авто' },
    { value: 'staff', label: 'Сотрудник' },
    { value: 'student', label: 'Ученик' },
    { value: 'parent', label: 'Родитель' }
]

const { isLoading: isSubmitting, execute: executeSubmit } = useAsyncAction(
    async () => {
        if (isResetMode.value) {
            const result = await userStore.confirmPasswordReset({
                token: resetToken.value,
                newPassword: newPassword.value,
                confirmPassword: confirmPassword.value
            })
            success.value =
                result?.data?.message || result?.message || 'Пароль обновлен. Теперь можно войти.'
            newPassword.value = ''
            confirmPassword.value = ''
            return
        }

        const result = await userStore.restorePassword({
            email: email.value,
            account_type: accountType.value
        })
        success.value =
            result?.data?.message ||
            result?.message ||
            'Если аккаунт найден, письмо уже отправлено.'
    },
    {
        onError: (err) => {
            error.value =
                err?._normalizedMessage ||
                err?.response?.data?.error?.message ||
                err?.message ||
                'Не удалось восстановить пароль.'
        }
    }
)

const submit = async () => {
    if (isSubmitting.value) return
    error.value = ''
    success.value = ''

    if (passwordsMismatch.value) {
        error.value = 'Пароли не совпадают.'
        return
    }

    await executeSubmit()
}

const goLogin = () => {
    router.push({ name: 'login' })
}
</script>

<template>
    <AuthCardShell
        :title="isResetMode ? 'Новый пароль' : 'Восстановление пароля'"
        :description="
            isResetMode
                ? 'Задайте новый пароль. После сохранения старые сессии будут завершены.'
                : 'Введите почту аккаунта, и мы отправим ссылку для сброса пароля.'
        "
        :error="error"
        :success="success"
        :mismatch="passwordsMismatch"
        @submit="submit"
    >
        <template v-if="isResetMode">
            <PasswordConfirmFields
                v-model:new-password="newPassword"
                v-model:confirm-password="confirmPassword"
                new-password-id="restore-new-password"
                confirm-password-id="restore-confirm-password"
                new-password-name="newPassword"
                confirm-password-name="confirmPassword"
                confirm-password-label="Повторите пароль"
                confirm-password-placeholder="********"
                :confirm-password-error="passwordsMismatch ? 'Пароли не совпадают.' : ''"
            />
        </template>

        <template v-else>
            <AppInput
                id="restore-email"
                v-model.trim="email"
                type="email"
                name="email"
                autocomplete="email"
                label="Эл. почта"
                placeholder="mail@example.com"
                required
                :error="error"
                class="restore-field"
            />

            <AppRadioGroup
                v-model="accountType"
                :options="accountOptions"
                name="restore-account-type"
                class="restore-account-types"
                aria-label="Тип аккаунта"
                :disabled="isSubmitting"
            />
        </template>

        <template #actions>
            <AppButton
                :type="'submit'"
                variant="primary"
                size="lg"
                class="w-100"
                :disabled="passwordsMismatch"
                :loading="isSubmitting"
            >
                {{ isResetMode ? 'Сохранить пароль' : 'Отправить ссылку' }}
            </AppButton>
            <AppButton variant="secondary" size="lg" class="f-s-14 w-100" @click="goLogin">
                Авторизация
            </AppButton>
        </template>
    </AuthCardShell>
</template>

<style scoped>
.restore-account-types :deep(.btn-radio) {
    width: auto;
    flex: 1 1 100px;
}
</style>
