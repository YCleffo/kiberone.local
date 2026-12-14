<script setup>
import { computed } from 'vue'
import { storeToRefs } from 'pinia'
import SettingsRow from '@/features/settings/components/SettingsRow.vue'
import { usePrivacySettingsStore } from '@/features/privacy/stores/privacySettingsStore.js'

const privacyStore = usePrivacySettingsStore()
const { settings, isLoading, savingKey } = storeToRefs(privacyStore)

const rows = computed(() => [
    {
        key: 'allow_messages',
        label: 'Личные сообщения',
        description: 'Разрешить другим участникам школы начинать и продолжать личные диалоги.'
    },
    {
        key: 'allow_audio_calls',
        label: 'Аудиозвонки',
        description: 'Разрешить собеседникам звонить без камеры.'
    },
    {
        key: 'allow_video_calls',
        label: 'Видеозвонки',
        description: 'Разрешить собеседникам начинать звонки с камерой.'
    },
    {
        key: 'allow_screen_share',
        label: 'Демонстрация экрана',
        description: 'Разрешить демонстрацию экрана во время звонка.'
    },
    {
        key: 'show_online_status',
        label: 'Статус в сети',
        description: 'Показывать участникам школы, что вы сейчас в сети.'
    }
])
</script>

<template>
    <div class="overlay-list no-box-shadow">
        <AppLoading v-if="isLoading" text="Загружаем настройки" />
        <SettingsRow
            v-for="row in rows"
            v-else
            :key="row.key"
            type="switch"
            :label="row.label"
            :description="row.description"
            :checked="settings[row.key]"
            :class="{ 'is-saving': savingKey === row.key }"
            @update:checked="privacyStore.update(row.key, $event)"
        />
    </div>
</template>
