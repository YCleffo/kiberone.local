<script setup>
import { computed } from 'vue'
import { storeToRefs } from 'pinia'
import SettingsRow from '@/shared/ui/forms/fields/SettingsRow.vue'
import { usePrivacySettingsStore } from '@/features/privacy/stores/privacySettingsStore.js'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'

const privacyStore = usePrivacySettingsStore()
const preferences = useUiPreferencesStore()
const { settings, isLoading, savingKey } = storeToRefs(privacyStore)

const rows = computed(() => [
    {
        key: 'allow_messages',
        label: 'Личные сообщения',
        description: 'Принимать личные сообщения от участников школы. Групповые чаты работают всегда.'
    },
    {
        key: 'allow_calls',
        label: 'Входящие звонки',
        description: 'Принимать аудио- и видеозвонки в личных чатах. При отключении текущий входящий звонок завершится.'
    },
    {
        key: 'show_online_status',
        label: 'Статус в сети',
        description: 'Показывать статус в сети и время последнего посещения'
    }
])
</script>

<template>
    <div class="overlay-list settings-list">
        <AppLoading v-if="isLoading" text="Загружаем настройки" />
        <SettingsRow
            v-for="row in rows"
            v-else
            :key="row.key"
            type="switch"
            :label="row.label"
            :description="row.description"
            :checked="settings[row.key]"
            :disabled="Boolean(savingKey)"
            :class="{ 'is-saving': savingKey === row.key }"
            @update:checked="privacyStore.update(row.key, $event)"
        />
        <SettingsRow
            type="switch"
            label="Предпросмотр уведомлений"
            description="Содержание уведомлений в шапке и всплывающих окнах"
            :checked="preferences.showNotificationPreviews"
            @update:checked="preferences.setAndPersistSetting('showNotificationPreviews', $event)"
        />
        <SettingsRow
            type="switch"
            label="Предпросмотр сообщений в чатах"
            description="Текст и имена файлов в списке чатов"
            :checked="preferences.showChatPreviews"
            @update:checked="preferences.setAndPersistSetting('showChatPreviews', $event)"
        />
    </div>
</template>
