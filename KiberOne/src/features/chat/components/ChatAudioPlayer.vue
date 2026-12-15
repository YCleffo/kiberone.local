<script setup>
import { computed } from 'vue'
import MediaButton from '@/features/media/components/core/MediaButton.vue'
import AudioPlayerShell from './AudioPlayerShell.vue'
import { useChatGlobalAudioStore } from '@/features/chat/stores/chatGlobalAudioStore.js'
import { getMediaFileName, normalizeMediaUrl } from '@/shared/media/fileHelpers.js'
import { parseMediaTrackName } from '@/features/media/lib/mediaHelpers.js'

const props = defineProps({
    src: {
        type: String,
        required: true
    },
    fileName: {
        type: String,
        default: ''
    },
    trackId: {
        type: [String, Number],
        default: ''
    }
})

const playerStore = useChatGlobalAudioStore()

const resolvedTrackId = computed(() => String(props.trackId || props.src))

const normalizedFileName = computed(() => {
    return (props.fileName || getMediaFileName(props.src) || 'audio').trim()
})

const trackMeta = computed(() => parseMediaTrackName(normalizedFileName.value))

const isActive = computed(() => {
    return playerStore.trackId === resolvedTrackId.value && playerStore.isVisible
})

const isPlaying = computed(() => isActive.value && playerStore.isPlaying)

const onToggle = () => {
    playerStore.toggleTrack({
        id: resolvedTrackId.value,
        src: normalizeMediaUrl(props.src),
        fileName: normalizedFileName.value
    })
}
</script>

<template>
    <div class="chat-audio-player f fdc g6" :class="{ active: isActive }">
        <AudioPlayerShell
            class="chat-audio-head"
            compact
            :title="trackMeta.title"
            :artist="trackMeta.artist"
            :current-time="isActive ? playerStore.currentTime : 0"
            :duration="isActive ? playerStore.duration : 0"
        >
            <template #leading>
                <MediaButton
                    button-class="audio-control f faic fjcc pointer"
                    :icon="isPlaying ? 'pause' : 'play'"
                    icon-size="24"
                    title="Воспроизведение / Пауза"
                    @click="onToggle"
                />
            </template>
        </AudioPlayerShell>
    </div>
</template>
