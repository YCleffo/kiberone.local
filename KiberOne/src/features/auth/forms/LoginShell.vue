<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import AppRadioGroup from '@/shared/ui/forms/choices/AppRadioGroup.vue'
import AuthCardShell from '@/features/auth/components/AuthCardShell.vue'

const router = useRouter()
const email = ref('')
const password = ref('')
const error = ref(null)

const userStore = useUserStore()
const parentStore = useParentStore()
const authStore = useAuthStore()

const accountTypes = ['student', 'parent', 'staff']
const storedAccountType = localStorage.getItem('lastLoginAccountType')
const loginRole = ref(accountTypes.includes(storedAccountType) ? storedAccountType : 'student')

const roleOptions = [
    { value: 'student', label: 'Ученик' },
    { value: 'parent', label: 'Родитель' },
    { value: 'staff', label: 'Учитель / сотрудник' }
]

const { isLoading: isSubmitting, execute: executeLogin } = useAsyncAction(
    async () => {
        error.value = null
        if (loginRole.value === 'parent') {
            const success = await parentStore.login(email.value, password.value)
            if (!success) return
            localStorage.setItem('lastLoginAccountType', loginRole.value)
            if (authStore.mustChangePassword) {
                router.push({ name: 'force-password-change' })
            }
        } else {
            const success = await userStore.login(email.value, password.value, loginRole.value)
            if (!success) return
            localStorage.setItem('lastLoginAccountType', loginRole.value)
            if (authStore.mustChangePassword) {
                router.push({ name: 'force-password-change' })
                return
            }
            const role = userStore.user?.role
            if (userStore.user?.actor_type === 'student') {
                router.push({ name: 'student-home' })
                return
            }
            if (role === 'Ученик') {
                router.push({ name: 'student-home' })
            } else {
                router.push({ name: 'home' })
            }
        }
    },
    {
        onError: () => { }
    }
)

const handleLogin = async () => {
    if (isSubmitting.value) return
    await executeLogin()
}
</script>
<template>
    <AuthCardShell title="Вход в дневник" :error="error || ''" @submit="handleLogin">
        <AppRadioGroup v-model="loginRole" :options="roleOptions" name="login-role" class="login-role-group"
            aria-label="Тип аккаунта" :disabled="isSubmitting" />

        <div class="f fdc g12">
            <AppInput id="login-email" v-model="email" type="email" name="email" autocomplete="username"
                label="Эл. почта" placeholder="mail@example.com" required :disabled="isSubmitting" />
            <AppInput id="login-password" v-model="password" type="password" name="password" autocomplete="current-password"
                label="Пароль" required :disabled="isSubmitting" />
        </div>

        <template #actions>
            <AppButton type="submit" variant="primary" size="lg" block :loading="isSubmitting">Войти</AppButton>
            <AppButton :to="{ name: 'restore-password' }" variant="ghost" size="sm">Забыли пароль?</AppButton>
        </template>
    </AuthCardShell>
</template>

<style scoped>
.login-role-group :deep(.btn-radio) {
    justify-content: flex-start;
    min-height: var(--control-height-medium);
    padding-inline: 16px;
}

.login-role-group :deep(.option-content) {
    flex-direction: row-reverse;
    justify-content: flex-end;
}
</style>
