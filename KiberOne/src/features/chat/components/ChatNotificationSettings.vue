<script setup>
import { computed } from 'vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import SettingsRow from '@/features/settings/components/SettingsRow.vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useChatNotificationSettingsStore } from '@/features/chat/stores/chatNotificationSettingsStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import AppForm from '@/shared/ui/forms/AppForm.vue'

const props = defineProps({
    chat: {
        type: Object,
        default: null
    },
    modalClass: {
        type: String,
        default: ''
    }
})

const chatStore = useChatStore()
const modalStore = useModalStore()
const notificationStore = useChatNotificationSettingsStore()

const targetChat = computed(() => props.chat || chatStore.currentChat)
const chatId = computed(() => targetChat.value?.id || null)
const chatName = computed(() => targetChat.value?.name || 'этого чата')
const settings = computed(() => notificationStore.getSettings(chatId.value))
const statusLabel = computed(() => notificationStore.getStatusLabel(chatId.value))
const isMutedTemporarily = computed(() =>
    Boolean(settings.value.mutedUntil && settings.value.mutedUntil > Date.now())
)
const isNotificationsDisabled = computed(() => !settings.value.notificationsEnabled)
const notificationMode = computed(() =>
    settings.value.notificationsEnabled ? 'enabled' : 'disabled'
)

const notificationModeOptions = [
    { label: 'Включить', value: 'enabled' },
    { label: 'Выключить', value: 'disabled' }
]

const muteDurations = [
    { label: '15 минут', value: 15 * 60 * 1000 },
    { label: '1 час', value: 60 * 60 * 1000 },
    { label: '8 часов', value: 8 * 60 * 60 * 1000 },
    { label: '1 день', value: 24 * 60 * 60 * 1000 }
]

const notificationDescription = computed(() => {
    if (isNotificationsDisabled.value)
        return 'Сообщения останутся в списке, но без всплывающих и системных уведомлений.'
    if (isMutedTemporarily.value)
        return 'Чат временно без уведомлений. Нажмите «Снять», чтобы вернуть сразу.'
    return 'Показывать всплывающие и системные уведомления по этому чату.'
})

const soundDescription = computed(() => {
    if (isNotificationsDisabled.value) return 'Недоступно, пока уведомления по чату выключены.'
    return settings.value.soundEnabled
        ? 'Звук включён для этого чата'
        : 'Звук выключен, уведомления остаются'
})

const mutedUntilLabel = computed(() => {
    const value = Number(settings.value.mutedUntil || 0)
    if (!value || value <= Date.now()) return ''

    const date = new Date(value)
    if (Number.isNaN(date.getTime())) return ''

    return date.toLocaleString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
    })
})

function enableNotifications() {
    if (!chatId.value) return
    notificationStore.enableNotifications(chatId.value)
}

function disableNotifications() {
    if (!chatId.value) return
    notificationStore.disableNotifications(chatId.value)
}

function setNotificationMode(value) {
    if (value === 'enabled') {
        enableNotifications()
        return
    }

    disableNotifications()
}

function setSoundEnabled(enabled) {
    if (!chatId.value || isNotificationsDisabled.value) return
    notificationStore.setSoundEnabled(chatId.value, enabled)
}

function muteFor(durationMs) {
    if (!chatId.value) return
    notificationStore.muteFor(chatId.value, durationMs)
}

function clearMute() {
    if (!chatId.value) return
    notificationStore.clearMute(chatId.value)
}

function resetSettings() {
    if (!chatId.value) return
    notificationStore.resetChatSettings(chatId.value)
}

function closeModal() {
    modalStore.closeModal()
}
</script>

<template>
    <AppForm class="f fdc g24 form__container form">
        <div class="f faic g12 w-100">
            <AppButton variant="primary" class="h-44 f faic fjcc">
                <AppIcon name="notification" :size="22" />
            </AppButton>
            <div class="f fdc g4 min-w-0">
                <span>Настройки только этого чата</span>
                <b class="text-ellipsis">{{ chatName }}</b>
                <span>{{ statusLabel }}</span>
            </div>
        </div>

        <div class="f fdc g12 w-100">
            <SettingsRow type="custom" label="Уведомления" :description="notificationDescription">
                <template #right>
                    <AppTabs
                        :model-value="notificationMode"
                        :items="notificationModeOptions"
                        variant="pills"
                        size="sm"
                        @update:model-value="setNotificationMode"
                    />
                </template>
            </SettingsRow>

            <SettingsRow
                type="switch"
                label="Звук уведомлений"
                :description="soundDescription"
                :checked="settings.soundEnabled"
                @update:checked="setSoundEnabled"
            />
        </div>

        <div class="f fdc g12 w-100">
            <div class="f fjcsb faic g12">
                <span>Выключить на время</span>
                <AppButton v-if="isMutedTemporarily" variant="primary" @click="clearMute">
                    Снять
                </AppButton>
            </div>

            <div class="f g6 fw-w w-100">
                <AppButton
                    v-for="duration in muteDurations"
                    :key="duration.value"
                    variant="primary"
                    class="f-g-1"
                    @click="muteFor(duration.value)"
                >
                    {{ duration.label }}
                </AppButton>
            </div>

            <p v-if="isMutedTemporarily">Временное отключение активно до {{ mutedUntilLabel }}.</p>
        </div>

        <AppFormActions
            cancel-text="Сбросить"
            submit-text="Готово"
            submit-type="button"
            @cancel="resetSettings"
            @submit="closeModal"
        />
    </AppForm>
</template>
<style scoped>
:global(.modal-content.modal-content--chat-notifications) {
    width: min(560px, calc(94vw / var(--ui-scale, 1)));
}
</style>
