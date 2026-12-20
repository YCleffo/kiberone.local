<script setup>
import SettingsChoiceOverlay from '@/shared/ui/navigation/controls/SettingsChoiceOverlay.vue'

defineProps({ currentSpeed: { type: String, default: 'normal' } })

const options = [
    { value: 'disabled', label: 'Отключить' },
    { value: 'fast', label: 'Быстрые' },
    { value: 'normal', label: 'Обычные' },
    { value: 'slow', label: 'Медленные' }
]
</script>

<template>
    <SettingsChoiceOverlay
        title="Анимации и эффекты"
        section-title="Скорость анимации"
        :model-value="currentSpeed"
        :options="options"
        @select="$emit('select', $event)"
        @close="$emit('close')"
    />
</template>
