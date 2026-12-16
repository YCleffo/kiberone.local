<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'

defineProps({
    isPlaying: { type: Boolean, default: false },
    hasPrevious: { type: Boolean, default: false },
    hasNext: { type: Boolean, default: false }
})

defineEmits(['previous', 'toggle', 'next'])
</script>

<template>
    <div class="audio-nav-controls f faic g6">
        <AppButton
            variant="ghost"
            size="sm"
            icon-only
            icon="audio-prev"
            icon-size="14"
            title="Предыдущий трек"
            :disabled="!hasPrevious"
            @click="$emit('previous')"
        />
        <AppButton
            variant="primary"
            size="sm"
            icon-only
            :icon="isPlaying ? 'pause' : 'play'"
            icon-size="16"
            title="Воспроизведение / Пауза"
            @click="$emit('toggle')"
        />
        <AppButton
            variant="ghost"
            size="sm"
            icon-only
            icon="audio-next"
            icon-size="14"
            title="Следующий трек"
            :disabled="!hasNext"
            @click="$emit('next')"
        />
    </div>
</template>
