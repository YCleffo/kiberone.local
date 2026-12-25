<script setup>
import { computed } from 'vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import SettingsRow from '@/shared/ui/forms/fields/SettingsRow.vue'

const emit = defineEmits(['pick-duration'])
const modalStore = useModalStore()

const isNotificationSoundEnabled = computed(() => modalStore.isNotificationSoundEnabled)
const isHapticsEnabled = computed(() => modalStore.isHapticsEnabled)
const isHapticAudioEnabled = computed(() => modalStore.isHapticAudioEnabled)
const notificationDuration = computed(() => modalStore.notificationDuration)

const currentNotificationDurationLabel = computed(() => {
    switch (notificationDuration.value) {
        case 3000:
            return '3 секунды (Быстро)'
        case 5000:
            return '5 секунд (Обычно)'
        case 8000:
            return '8 секунд (Долго)'
        case 0:
            return 'Не скрывать (Вручную)'
        default:
            return `${notificationDuration.value / 1000} сек.`
    }
})

const rows = computed(() => [
    {
        type: 'switch',
        label: 'Системные звуки',
        description: 'Звуки уведомлений, ошибок и вызовов',
        checked: isNotificationSoundEnabled.value,
        action: () => modalStore.toggleSetting('isNotificationSoundEnabled')
    },
    {
        type: 'switch',
        label: 'Тактильный отклик',
        description: 'Вибрация при взаимодействии',
        checked: isHapticsEnabled.value,
        action: () => modalStore.toggleSetting('isHapticsEnabled')
    },
    {
        type: 'switch',
        label: 'Звук нажатия',
        description: 'Мягкий щелчок при нажатии',
        checked: isHapticAudioEnabled.value,
        action: () => modalStore.toggleSetting('isHapticAudioEnabled')
    },
    {
        type: 'picker',
        label: 'Время всплывающих уведомлений',
        value: currentNotificationDurationLabel.value,
        description: 'Длительность показа',
        action: () => emit('pick-duration')
    }
])
</script>

<template>
    <div class="overlay-list settings-list">
        <SettingsRow
            v-for="(setting, idx) in rows"
            :key="`notif-${idx}`"
            :type="setting.type"
            :label="setting.label"
            :description="setting.description"
            :checked="setting.checked"
            :value="setting.value"
            @update:checked="setting.action"
            @action="setting.action"
        />
    </div>
</template>
