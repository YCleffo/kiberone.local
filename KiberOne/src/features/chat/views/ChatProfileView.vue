<script setup>
import { fetchChatUserProfile } from '@/features/chat/services/chatApi.js'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ChatIdentityHeader from '@/features/chat/components/ChatIdentityHeader.vue'

const route = useRoute()
const router = useRouter()

const profile = ref(null)
const isLoading = ref(false)
const errorMessage = ref('')

const userId = computed(() => Number(route.params.userId || 0))
const fromChatId = computed(() => Number(route.query.fromChat || 0))

const fullName = computed(() => {
    const first_name = profile.value?.first_name || ''
    const last_name = profile.value?.last_name || ''
    const name = `${first_name} ${last_name}`.trim()
    return name || 'Участник'
})

const roleLabel = computed(() => {
    if (!profile.value) return 'Профиль'
    if (profile.value.role_label) return profile.value.role_label
    return profile.value.chat_role === 'teacher' ? 'Сотрудник' : 'Ученик'
})

const onlineText = computed(() => {
    if (!profile.value) return '—'
    if (Number(profile.value.is_online || 0) === 1 || profile.value.is_online === true)
        return 'В сети'
    return (
        formatLastVisitForProfile(profile.value.last_visit || profile.value.last_visit) ||
        'был(а) недавно'
    )
})

const initials = computed(() => {
    const first = String(profile.value?.first_name || '')
        .trim()
        .charAt(0)
    const last = String(profile.value?.last_name || '')
        .trim()
        .charAt(0)
    return `${first}${last}`.trim().toUpperCase() || 'U'
})

const profileRows = computed(() => {
    const rows = []
    if (!profile.value) return rows

    rows.push({ label: 'Статус', value: onlineText.value })
    rows.push({ label: 'Роль', value: roleLabel.value })

    if (profile.value.group_name || profile.value.groupName) {
        rows.push({ label: 'Группа', value: profile.value.group_name || profile.value.groupName })
    }

    if (profile.value.email) {
        rows.push({ label: 'Эл. почта', value: profile.value.email })
    }

    if (profile.value.birthdate) {
        const age = getAge(profile.value.birthdate)
        const ageSuffix = age !== null ? ` (${getAgePlural(age)})` : ''
        rows.push({
            label: 'День рождения',
            value: `${formatDate(profile.value.birthdate)}${ageSuffix}`
        })
    }

    return rows
})

function normalizeProfilePayload(payload) {
    const data = payload?.data || payload || {}
    return data.profile || data.user || data
}

async function loadProfile() {
    if (!userId.value) {
        errorMessage.value = 'Некорректный ID участника.'
        profile.value = null
        return
    }

    isLoading.value = true
    errorMessage.value = ''

    try {
        const response = await fetchChatUserProfile(userId.value)
        const nextProfile = normalizeProfilePayload(response.data)
        if (!nextProfile || !nextProfile.id) {
            throw new Error('Профиль не найден')
        }
        profile.value = nextProfile
    } catch (error) {
        profile.value = null
        errorMessage.value =
            error.response?.data?.error?.message ||
            error.response?.data?.message ||
            error.message ||
            'Не удалось загрузить профиль.'
    } finally {
        isLoading.value = false
    }
}

function goBack() {
    if (window.history.length > 1) {
        router.back()
        return
    }

    if (fromChatId.value) {
        router.push({ name: 'chat', params: { chatId: fromChatId.value } })
        return
    }

    router.push({ name: 'chat' })
}

function goToChat() {
    if (fromChatId.value) {
        router.push({ name: 'chat', params: { chatId: fromChatId.value } })
        return
    }
    router.push({ name: 'chat' })
}

function formatLastVisitForProfile(value) {
    if (!value) return ''

    const date = new Date(String(value).replace(' ', 'T'))
    if (Number.isNaN(date.getTime())) return ''

    const now = new Date()
    const startOfDay = (target) =>
        new Date(target.getFullYear(), target.getMonth(), target.getDate())
    const msInDay = 24 * 60 * 60 * 1000
    const daysDiff = Math.floor((startOfDay(now) - startOfDay(date)) / msInDay)
    const timePart = date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })

    if (daysDiff <= 0) return `был(а) сегодня в ${timePart}`
    if (daysDiff === 1) return `был(а) вчера в ${timePart}`
    if (daysDiff === 2) return `был(а) позавчера в ${timePart}`

    const datePart = date.toLocaleDateString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric'
    })

    return `был(а) ${datePart} в ${timePart}`
}

function formatDate(value) {
    if (!value) return ''
    const date = new Date(String(value).replace(' ', 'T'))
    if (Number.isNaN(date.getTime())) return String(value)

    return date.toLocaleDateString('ru-RU', {
        day: '2-digit',
        month: 'long',
        year: 'numeric'
    })
}

function getAge(birthdateString) {
    if (!birthdateString) return null
    const birthDate = new Date(String(birthdateString).replace(' ', 'T'))
    if (Number.isNaN(birthDate.getTime())) return null
    const today = new Date()
    let age = today.getFullYear() - birthDate.getFullYear()
    const m = today.getMonth() - birthDate.getMonth()
    if (m < 0 || (m === 0 && today.getDate() < birthDate.getDate())) {
        age--
    }
    return age
}

function getAgePlural(age) {
    const lastDigit = age % 10
    const lastTwoDigits = age % 100
    if (lastTwoDigits >= 11 && lastTwoDigits <= 14) {
        return `${age} лет`
    }
    if (lastDigit === 1) {
        return `${age} год`
    }
    if (lastDigit >= 2 && lastDigit <= 4) {
        return `${age} года`
    }
    return `${age} лет`
}

watch(userId, loadProfile)
onMounted(loadProfile)
</script>

<template>
    <section class="chat-profile-page f fdc g24 u__s">
        <header class="chat-profile-top f faic fjcsb g12">
            <AppButton variant="secondary" class="f faic fjcc g6" @click="goBack" hint-u="Назад">
                <AppIcon name="back-arrow" :size="20" />
                <span>Назад</span>
            </AppButton>
            <AppButton
                variant="secondary"
                class="f faic fjcc g6"
                @click="goToChat"
                hint-u="Вернуться в чат"
            >
                <AppIcon name="chat" :size="20" />
                <span>К чату</span>
            </AppButton>
        </header>

        <div v-if="isLoading" class="chat-profile-state f fdc faic fjcc g12">
            <AppIcon name="refresh" :size="36" class="chat-profile-spin" />
            <p>Загружаем профиль…</p>
        </div>

        <div
            v-else-if="errorMessage"
            class="chat-profile-state chat-profile-state--error f fdc faic fjcc g12"
        >
            <AppIcon name="cross" :size="42" />
            <h2>Не удалось открыть профиль</h2>
            <p>{{ errorMessage }}</p>
            <AppButton variant="secondary" @click="loadProfile"> Повторить </AppButton>
        </div>

        <template v-else-if="profile">
            <ChatIdentityHeader
                direction="column"
                :avatar-src="profile.avatar"
                :is-online="Number(profile.is_online || 0) === 1 || profile.is_online === true"
                :name="fullName"
                :initials="initials"
                :avatar-size="142"
                class="chat-profile-hero"
            >
                <template #subtitle> {{ roleLabel }} · {{ onlineText }} </template>
            </ChatIdentityHeader>

            <section class="chat-profile-card f fdc g12">
                <h2>Информация</h2>
                <div class="chat-profile-info f fdc g12">
                    <div
                        v-for="row in profileRows"
                        :key="row.label"
                        class="chat-profile-info-row f faic fjcsb g12"
                    >
                        <span>{{ row.label }}</span>
                        <strong>{{ row.value }}</strong>
                    </div>
                </div>
            </section>
        </template>
    </section>
</template>
<style scoped>
.chat-profile-page {
    width: 100%;
    box-sizing: border-box;
    padding: var(--padding-24);
    color: var(--text-primary);
}

.chat-profile-top,
.chat-profile-hero,
.chat-profile-card,
.chat-profile-state {
    background-color: var(--surface-control);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
    border-radius: var(--ui-radius);
}

.chat-profile-top {
    padding: var(--padding-12);
}

.chat-profile-hero {
    min-height: 300px;
    padding: var(--padding-24) var(--padding-24);
    text-align: center;
}

.chat-profile-title h1,
.chat-profile-title p,
.chat-profile-card h2,
.chat-profile-state h2,
.chat-profile-state p {
    margin: 0;
}

.chat-profile-title h1 {
    font-size: clamp(var(--font-size-28), calc(4vw / var(--ui-scale, 1)), 46px);
    font-weight: 600;
}

.chat-profile-title p {
    color: var(--text-secondary);
    font-size: var(--font-size-16, var(--font-size-16));
}

.chat-profile-card {
    padding: var(--padding-24);
}

.chat-profile-card h2 {
    font-size: var(--font-size-24);
    font-weight: 600;
}

.chat-profile-info-row {
    min-height: 52px;
    padding: 0 var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
}

.chat-profile-info-row span {
    color: var(--text-secondary);
}

.chat-profile-info-row strong {
    text-align: right;
    font-weight: 600;
}

.chat-profile-state {
    min-height: 360px;
    padding: var(--padding-24);
    text-align: center;
}

.chat-profile-state--error {
    background: var(--status-danger-text-soft);
    color: var(--status-danger-text);
}

.chat-profile-spin {
    animation: k-spin var(--motion-duration-long) var(--motion-ease-linear) infinite;
}

@media (max-width: 768px) {
    .chat-profile-page {
        width: 100%;
        padding: var(--padding-12);
    }

    .chat-profile-top,
    .chat-profile-info-row {
        align-items: stretch;
        flex-direction: column;
    }

    .chat-profile-top .btn {
        width: 100%;
    }

    .chat-profile-info-row strong {
        text-align: left;
    }
}
</style>
