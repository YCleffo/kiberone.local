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
            class="audio-nav-btn pointer f faic fjcc"
            icon="audio-prev"
            icon-size="14"
            title="Предыдущий трек"
            :disabled="!hasPrevious"
            @click="$emit('previous')"
        />
        <AppButton
            class="audio-control f faic fjcc pointer"
            :icon="isPlaying ? 'pause' : 'play'"
            icon-size="16"
            title="Воспроизведение / Пауза"
            @click="$emit('toggle')"
        />
        <AppButton
            class="audio-nav-btn pointer f faic fjcc"
            icon="audio-next"
            icon-size="14"
            title="Следующий трек"
            :disabled="!hasNext"
            @click="$emit('next')"
        />
    </div>
</template>
