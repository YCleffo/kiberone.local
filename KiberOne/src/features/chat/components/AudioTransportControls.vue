<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'

defineProps({
    isPlaying: { type: Boolean, default: false },
    hasPrevious: { type: Boolean, default: false },
    hasNext: { type: Boolean, default: false },
    showTrackNavigation: { type: Boolean, default: true }
})

defineEmits(['previous', 'toggle', 'next'])
</script>

<template>
    <div class="audio-nav-controls f faic g6">
        <AppButton
            v-if="showTrackNavigation"
            variant="ghost"
            size="sm"
            icon-only
            icon="audio-prev"
            icon-size="14"
            hint-u="Предыдущий трек"
            aria-label="Предыдущий трек"
            :disabled="!hasPrevious"
            @click="$emit('previous')"
        />
        <AppButton
            variant="primary"
            size="sm"
            icon-only
            :icon="isPlaying ? 'pause' : 'play'"
            icon-size="16"
            :hint-u="isPlaying ? 'Пауза' : 'Воспроизвести'"
            :aria-label="isPlaying ? 'Пауза' : 'Воспроизвести'"
            @click="$emit('toggle')"
        />
        <AppButton
            v-if="showTrackNavigation"
            variant="ghost"
            size="sm"
            icon-only
            icon="audio-next"
            icon-size="14"
            hint-u="Следующий трек"
            aria-label="Следующий трек"
            :disabled="!hasNext"
            @click="$emit('next')"
        />
    </div>
</template>
