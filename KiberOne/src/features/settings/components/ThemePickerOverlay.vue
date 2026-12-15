<script setup>
import SettingsChoiceOverlay from '@/features/settings/components/SettingsChoiceOverlay.vue'
import { THEME_OPTIONS } from '@/app/theme/palette.js'

defineProps({ currentTheme: { type: String, default: '' } })

const options = THEME_OPTIONS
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
