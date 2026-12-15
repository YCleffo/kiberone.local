<script setup>
import SettingsChoiceOverlay from '@/features/settings/components/SettingsChoiceOverlay.vue'

defineProps({ currentTheme: { type: String, default: '' } })

const options = [
    { value: 'light', label: 'Светлая', icon: 'sun' },
    { value: 'dark', label: 'Темная', icon: 'moon' },
    { value: 'darkPurple', label: 'Красная', icon: 'theme-red' }
]
</script>

<template>
    <SettingsChoiceOverlay
        title="Тема оформления"
        section-title="Визуальный стиль"
        :model-value="currentTheme"
        :options="options"
        @select="$emit('select', $event)"
        @close="$emit('close')"
    />
</template>
