<script setup>
import { computed, onMounted, ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData, getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

defineProps({
    isModalMode: {
        type: Boolean,
        default: false
    }
})

const errorModalStore = useErrorModalStore()
const successModalStore = useSuccessModalStore()

const sessions = ref([])
const isLoading = ref(false)
const busySessionId = ref(null)
const isRevokingOthers = ref(false)
const loadError = ref('')

const otherSessions = computed(() => sessions.value.filter((session) => !session.current))
const hasSessions = computed(() => sessions.value.length > 0)
const hasOtherSessions = computed(() => otherSessions.value.length > 0)
const currentSession = computed(() => sessions.value.find((session) => session.current) || null)

const loadSessions = async () => {
    isLoading.value = true
    loadError.value = ''

    try {
        const response = await api.get(apiConfig.authSessionsV1)
        const payload = unwrapApiData(response)
        sessions.value = Array.isArray(payload.sessions) ? payload.sessions : []
        const authStore = useAuthStore()
        authStore.activeSessionsCount = sessions.value.length
    } catch (error) {
        const message = getApiErrorMessage(error, 'Не удалось загрузить активные сессии.')
        loadError.value = message
        errorModalStore.openErrorModal(message)
    } finally {
        isLoading.value = false
    }
}

const formatDate = (value) => {
    if (!value) return 'Нет данных'

    const date = new Date(String(value).replace(' ', 'T'))
    if (Number.isNaN(date.getTime())) {
        return 'Нет данных'
    }

    return new Intl.DateTimeFormat('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    }).format(date)
}

const deviceTitle = (session) => {
    if (session.current) {
        return 'Текущее устройство'
    }

    const device = session.device || {}
    const parts = [device.browser, device.platform].filter(Boolean)
    return parts.length > 0 ? parts.join(' / ') : 'Другая активная сессия'
}

const deviceCaption = (session) => {
    const device = session.device || {}
    if (device.browser || device.platform || device.screen) {
        return [device.browser, device.platform, device.screen].filter(Boolean).join(' · ')
    }

    return 'Данные устройства защищены'
}

const deviceLocation = (session) => {
    const device = session.device || {}
    const location = device.location || device.city || 'Местоположение не определено'
    return device.ip_address ? `${location} · IP ${device.ip_address}` : location
}

const revokeSession = async (session) => {
    if (!session?.id || session.current) return

    busySessionId.value = session.id
    try {
        await api.delete(`${apiConfig.authSessionsV1}/${session.id}`)
        sessions.value = sessions.value.filter((item) => item.id !== session.id)
        const authStore = useAuthStore()
        authStore.activeSessionsCount = sessions.value.length
        successModalStore.opensuccessModal('Готово', 'Сессия завершена')
        await loadSessions()
    } catch (error) {
        errorModalStore.openErrorModal(getApiErrorMessage(error, 'Не удалось завершить сессию.'))
    } finally {
        busySessionId.value = null
    }
}

const confirmRevokeSession = async (session) => {
    if (!session || session.current) return

    await confirmAction({
        title: 'Завершить сессию?',
        message: 'Завершить выбранную сессию?',
        variant: 'warning',
        confirmText: 'Завершить',
        action: async () => {
            await revokeSession(session)
        }
    })
}

const revokeOtherSessions = async () => {
    if (!hasOtherSessions.value) return

    isRevokingOthers.value = true
    try {
        const response = await api.post(apiConfig.authRevokeOtherSessionsV1, {})
        const payload = unwrapApiData(response)
        successModalStore.opensuccessModal('Готово', `Завершено сессий: ${payload.revoked || 0}`)
        await loadSessions()
    } catch (error) {
        errorModalStore.openErrorModal(
            getApiErrorMessage(error, 'Не удалось завершить остальные сессии.')
        )
    } finally {
        isRevokingOthers.value = false
    }
}

const confirmRevokeOtherSessions = async () => {
    if (!hasOtherSessions.value) return

    await confirmAction({
        title: 'Завершить сессии?',
        message: 'Завершить все остальные сессии?',
        variant: 'warning',
        confirmText: 'Завершить',
        action: async () => {
            await revokeOtherSessions()
        }
    })
}

onMounted(loadSessions)
</script>

<template>
    <section
        class="active-sessions-panel f fdc g12"
        :class="{ 'active-sessions-panel--modal': isModalMode }"
    >
        <div
            class="active-sessions-header f faic fjcsb g12"
            :class="{ 'active-sessions-header--modal': isModalMode }"
        >
            <div class="active-sessions-heading f fdc g4">
                <h4>Активные сессии</h4>
                <span>Управление устройствами, где выполнен вход в аккаунт</span>
            </div>
            <div class="active-sessions-actions f faic g6">
                <AppButton
                    class="session-icon-btn f faic fjcc pointer"
                    :disabled="isLoading"
                    title="Обновить"
                    @click="loadSessions"
                >
                    <AppIcon name="refresh" color="var(--white)" />
                </AppButton>
                <AppButton
                    variant="primary"
                    class="session-bulk-btn f faic fjcc g6 pointer"
                    :disabled="!hasOtherSessions || isRevokingOthers"
                    @click="confirmRevokeOtherSessions"
                >
                    <span>{{ isRevokingOthers ? 'Завершаем...' : 'Завершить остальные' }}</span>
                    <AppIcon name="logout" color="var(--white)" />
                </AppButton>
            </div>
        </div>

        <AppLoading v-if="isLoading && !hasSessions" text="Загрузка..." class="sessions-empty" />

        <AppEmptyState
            v-else-if="loadError && !hasSessions"
            :title="loadError"
            class="sessions-empty"
        />

        <AppEmptyState
            v-else-if="!hasSessions"
            title="Нет активных сессий"
            class="sessions-empty"
        />

        <div v-else class="sessions-list f fdc g12">
            <div v-if="currentSession" class="session-section f fdc g6">
                <span class="session-section-title">Текущая сессия</span>
                <article class="session-row session-row--current f faic fjcsb g12">
                    <div class="session-device-icon f faic fjcc">
                        <AppIcon name="lk" color="var(--white)" />
                    </div>
                    <div class="session-main f1 f fdc g6">
                        <div class="session-title f faic g6">
                            <strong>{{ deviceTitle(currentSession) }}</strong>
                            <AppBadge variant="primary" class="session-badge">Текущая</AppBadge>
                        </div>
                        <div class="session-meta f fw g12">
                            <span>{{ deviceCaption(currentSession) }}</span>
                            <span>{{ deviceLocation(currentSession) }}</span>
                            <span
                                >Активность: {{ formatDate(currentSession.last_activity_at) }}</span
                            >
                            <span>Вход: {{ formatDate(currentSession.created_at) }}</span>
                        </div>
                    </div>
                </article>
            </div>

            <div v-if="otherSessions.length" class="session-section f fdc g6">
                <span class="session-section-title"
                    >Другие подключения · {{ otherSessions.length }}</span
                >
                <article
                    v-for="session in otherSessions"
                    :key="session.id"
                    class="session-row f faic fjcsb g12"
                >
                    <div class="session-device-icon f faic fjcc">
                        <AppIcon name="lk" color="var(--blue__white)" />
                    </div>
                    <div class="session-main f fdc g6">
                        <div class="session-title f faic g6">
                            <strong>{{ deviceTitle(session) }}</strong>
                        </div>
                        <div class="session-meta f fw g12">
                            <span>{{ deviceCaption(session) }}</span>
                            <span>{{ deviceLocation(session) }}</span>
                            <span>Активность: {{ formatDate(session.last_activity_at) }}</span>
                            <span>Вход: {{ formatDate(session.created_at) }}</span>
                        </div>
                    </div>

                    <AppButton
                        class="session-kill-btn f faic fjcc pointer"
                        :disabled="busySessionId === session.id"
                        title="Завершить сессию"
                        @click="confirmRevokeSession(session)"
                    >
                        <span>{{
                            busySessionId === session.id ? 'Завершаем...' : 'Завершить'
                        }}</span>
                        <AppIcon name="logout" color="var(--white)" />
                    </AppButton>
                </article>
            </div>
        </div>
    </section>
</template>
<style scoped>
.active-sessions-panel {
    width: 100%;
    min-height: 0;
    padding: var(--padding-24);
    border-radius: var(--border-radius-20);
    background: var(--surface-primary);
    color: var(--blue__white);
}

.active-sessions-panel.active-sessions-panel--modal {
    padding: 0;
    border-radius: var(--border-radius-0);
    background: var(--transparent);
}

.active-sessions-header {
    padding-bottom: var(--padding-12);
    box-shadow: inset 0 -1px 0 var(--main-color-mutted-2);
}

.active-sessions-heading h4 {
    color: var(--blue__white);
    font-size: 20px;
    font-weight: 700;
}

.active-sessions-actions {
    flex: 0 0 auto;
}

.session-icon-btn {
    width: 40px;
    height: 40px;
    flex: 0 0 40px;
    border-radius: var(--border-radius-100);
    background: var(--main-color);
}

.session-bulk-btn {
    min-height: 40px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--red);
    color: var(--white);
    white-space: nowrap;
}

.session-icon-btn:disabled,
.session-kill-btn:disabled,
.session-bulk-btn:disabled {
    cursor: default;
    opacity: 0.45;
}

.sessions-empty {
    min-height: 120px;
    padding: var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    color: var(--blue__white);
    text-align: center;
}

.sessions-list {
    max-height: min(590px, 65dvh);
    overflow: auto;
    padding-right: var(--padding-6);
}

.session-section-title {
    color: var(--blue__white);
    font-size: 12px;
    font-weight: 700;
}

.session-row {
    min-width: 0;
    min-height: 82px;
    padding: var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    color: var(--blue__white);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
}

.session-row--current {
    background: var(--red-bridge-mutted-35);
    box-shadow: inset 0 0 0 1px var(--status-danger-mutted-45);
}

.session-device-icon {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    border-radius: var(--border-radius-100);
    background: var(--main-color-mutted-1);
}

.session-row--current .session-device-icon {
    background: var(--red);
}

.session-main {
    min-width: 0;
    flex: 1;
}

.session-title {
    min-width: 0;
}

.session-title strong {
    min-width: 0;
    overflow: hidden;
    color: var(--blue__white);
    text-overflow: ellipsis;
    white-space: nowrap;
    font-weight: 700;
}

.session-badge {
    flex: 0 0 auto;
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--red);
    color: var(--white);
    font-size: 10px;
}

.session-meta {
    color: var(--blue__white-mutted-7);
    font-size: 11px;
    line-height: 1.4;
}

.session-kill-btn {
    min-height: 36px;
    flex: 0 0 auto;
    padding: 0 var(--padding-12);
    gap: var(--gap-6);
    border-radius: var(--border-radius-20);
    background: var(--red);
    color: var(--white);
    font-size: 10px;
}

@media (max-width: 700px) {
    .active-sessions-header,
    .active-sessions-actions,
    .session-row {
        align-items: stretch;
        flex-direction: column;
    }

    .active-sessions-actions,
    .session-icon-btn,
    .session-kill-btn,
    .session-bulk-btn {
        width: 100%;
    }

    .session-icon-btn {
        border-radius: var(--border-radius-20);
    }

    .sessions-list {
        max-height: none;
        padding-right: 0;
    }
}
</style>
