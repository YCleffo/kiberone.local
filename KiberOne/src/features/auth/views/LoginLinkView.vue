<script setup>
import { isStudentAccount } from '@/shared/lib/roleLabels.js'
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useUserStore } from '@/features/student/public/user.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import AuthCardShell from '@/features/auth/components/AuthCardShell.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'

const route = useRoute()
const router = useRouter()
const userStore = useUserStore()
const authStore = useAuthStore()

const loading = ref(true)
const done = ref(false)
const error = ref('')

const goLogin = () => {
    router.replace({ name: 'login' })
}

const consume = async () => {
    const token = String(route.query.token || '').trim()
    if (!token) {
        error.value = 'Ссылка неполная: отсутствует токен входа.'
        loading.value = false
        return
    }

    loading.value = true
    error.value = ''
    const result = await userStore.loginWithLink(token)
    loading.value = false

    if (!result?.success) {
        error.value = result?.message || 'Ссылка для входа недействительна.'
        return
    }

    done.value = true
    if (authStore.mustChangePassword) {
        router.replace({ name: 'force-password-change' })
        return
    }
    if (
        isStudentAccount(authStore.account) || isStudentAccount(userStore.user)
    ) {
        router.replace({ name: 'student-home' })
    } else {
        router.replace({ name: 'home' })
    }
}

onMounted(() => {
    void consume()
})
</script>

<template>
    <AuthCardShell
        title="Вход по ссылке"
        :description="
            loading
                ? 'Проверяем ссылку и выполняем вход...'
                : 'Одноразовая ссылка для входа ученика'
        "
        :error="error"
    >
        <p v-if="loading" class="restore-message" role="status">
            Авторизация... Пожалуйста, подождите.
        </p>
        <p v-else-if="done" class="restore-message restore-message-success" role="status">
            Вход выполнен. Перенаправляем в дневник...
        </p>

        <template #actions>
            <AppButton
                v-if="loading"
                type="button"
                variant="secondary"
                size="lg"
                class="w-100"
                loading
                disabled
            >
                Подождите...
            </AppButton>
            <AppButton
                v-else-if="error"
                type="button"
                variant="primary"
                size="lg"
                class="w-100"
                @click="goLogin"
            >
                Перейти ко входу
            </AppButton>
        </template>
    </AuthCardShell>
</template>
