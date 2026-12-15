<script setup>
import MediaProgress from '@/features/media/components/core/MediaProgress.vue'

defineProps({
    id: { type: String, required: true },
    currentTime: { type: Number, default: 0 },
    duration: { type: Number, default: 0 },
    progress: { type: Number, default: 0 }
})

defineEmits(['seek', 'interaction-start', 'interaction-end'])
</script>

<template>
    <div class="audio-timeline">
        <MediaProgress
            :id="id"
            :name="id.replaceAll('-', '_')"
            :model-value="currentTime"
            min="0"
            :max="duration || 0"
            step="0.1"
            input-class="timeline-range"
            aria-label="Позиция трека"
            :progress="progress"
            @input="$emit('seek', $event)"
            @interaction-start="$emit('interaction-start')"
            @interaction-end="$emit('interaction-end')"
        />
    </div>
</template>
