<script setup>
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import AuthCardShell from '@/features/auth/components/AuthCardShell.vue'
import PasswordConfirmFields from '@/features/auth/components/PasswordConfirmFields.vue'

const router = useRouter()
const authStore = useAuthStore()

const oldPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const error = ref('')
const success = ref('')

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

const passwordEndpoint = computed(() => {
    if (accountType.value === 'parent') return apiConfig.updateParentPassword
    if (accountType.value === 'student') return apiConfig.updateStudentPassword
    if (accountType.value === 'staff') return apiConfig.updatePassword
    return null
})

const homeRouteName = computed(() => {
    if (accountType.value === 'parent') return 'parent-home'
    if (accountType.value === 'student') return 'student-home'
    return 'home'
})

const { isLoading: isSubmitting, execute: executeSubmit } = useAsyncAction(
    async () => {
        await api.post(
            passwordEndpoint.value,
            {
                oldPassword: oldPassword.value,
                newPassword: newPassword.value,
                confirmPassword: confirmPassword.value
            },
            { skipUnauthorizedLogout: true }
        )

        success.value = 'Пароль обновлен.'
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

const submit = async () => {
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

const logout = () => {
    authStore.logout({ silent: false })
}
</script>

<template>
    <AuthCardShell title="Смените временный пароль"
        :description="`${displayName}, для продолжения работы задайте новый постоянный пароль.`" :error="error"
        :success="success" :mismatch="passwordsMismatch" @submit="submit">
        <AppInput
            id="force-current-password"
            v-model="oldPassword"
            type="password"
            name="oldPassword"
            label="Текущий временный пароль"
            autocomplete="current-password"
            required
            class="restore-field"
        />

        <PasswordConfirmFields v-model:new-password="newPassword" v-model:confirm-password="confirmPassword"
            new-password-id="force-new-password" confirm-password-id="force-confirm-password"
            new-password-name="newPassword" confirm-password-name="confirmPassword" />

        <template #actions>
            <AppButton type="submit" variant="primary" class="w-100 h-55" :disabled="passwordsMismatch" :loading="isSubmitting">
                Сменить пароль
            </AppButton>
            <AppButton variant="danger" class="f-s-14 w-100 h-55" :disabled="isSubmitting" @click="logout">
                Выйти
            </AppButton>
        </template>
    </AuthCardShell>
</template>
