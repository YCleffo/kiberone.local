<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { normalizeMediaUrl } from '@/shared/media/fileHelpers.js'
import {
    samplePeaksForBars,
    extractPeaksFromAudioBuffer
} from '@/features/media/public/audioPeaks.js'
import { loadVoiceWaveform } from '@/features/chat/lib/voiceWaveform.js'
import { useChatGlobalAudioStore } from '@/features/chat/stores/chatGlobalAudioStore.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
    src: { type: String, required: true },
    fileName: { type: String, default: 'Голосовое сообщение' }
})

const playerStore = useChatGlobalAudioStore()
const canvasRef = ref(null)
const peaks = ref([])
const error = ref('')
const normalizedSrc = computed(() => normalizeMediaUrl(props.src))
const trackId = computed(() => `voice:${normalizedSrc.value}`)
const isActive = computed(() => String(playerStore.trackId || '') === trackId.value)
const isPlaying = computed(() => isActive.value && Boolean(playerStore.isPlaying))
const currentTime = computed(() => (isActive.value ? Number(playerStore.currentTime || 0) : 0))
const duration = computed(() => (isActive.value ? Number(playerStore.duration || 0) : 0))
const progress = computed(() => (duration.value ? currentTime.value / duration.value : 0))

let resizeObserver = null
let visibilityObserver = null
let request = null
let visible = false
let loadedSrc = null

const formatTime = (value) => {
    const total = Math.max(0, Math.floor(Number(value) || 0))
    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`
}

const drawWaveform = () => {
    const canvas = canvasRef.value
    if (!canvas) return
    const rect = canvas.getBoundingClientRect()
    const ratio = window.devicePixelRatio || 1
    const width = Math.max(1, Math.floor(rect.width))
    const height = Math.max(1, Math.floor(rect.height))
    canvas.width = width * ratio
    canvas.height = height * ratio
    const ctx = canvas.getContext('2d')
    if (!ctx) return
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0)
    ctx.clearRect(0, 0, width, height)

    const values = peaks.value.length
        ? samplePeaksForBars(peaks.value, Math.max(24, Math.floor(width / 3)))
        : []
    const barGap = 2
    const barWidth = values.length
        ? Math.max(1, (width - (values.length - 1) * barGap) / values.length)
        : 0
    const playedWidth = width * progress.value
    const styles = getComputedStyle(canvas)
    const waveColor =
        styles.getPropertyValue('--interactive-color').trim() ||
        styles.getPropertyValue('--main-color').trim() ||
        'currentColor'
    ctx.save()
    ctx.fillStyle = waveColor
    ctx.globalAlpha = 0.18
    ctx.fillRect(0, 0, playedWidth, height)

    values.forEach((value, index) => {
        const x = index * (barWidth + barGap)
        const amplitude = Math.max(3, value * (height - 6))
        const y = (height - amplitude) / 2
        ctx.globalAlpha = x + barWidth / 2 <= playedWidth ? 1 : 0.38
        ctx.fillStyle = waveColor
        ctx.fillRect(x, y, barWidth, amplitude)
    })
    ctx.restore()
}

const cancelPeaks = () => {
    request?.abort()
    request = null
}
const loadPeaks = async () => {
    const src = normalizedSrc.value
    if (!visible || !src || request || loadedSrc === src) return
    const controller = new AbortController()
    request = controller
    try {
        const result = await loadVoiceWaveform(src, controller.signal, extractPeaksFromAudioBuffer)
        if (!controller.signal.aborted && normalizedSrc.value === src) {
            peaks.value = result
            loadedSrc = src
            await nextTick()
            drawWaveform()
        }
    } catch {
        if (!controller.signal.aborted) peaks.value = []
    } finally {
        if (request === controller) request = null
    }
}

const togglePlayback = () => {
    error.value = ''
    playerStore.toggleTrack({
        id: trackId.value,
        src: normalizedSrc.value,
        fileName: props.fileName
    })
}

const seek = (event) => {
    if (!isActive.value || !duration.value) return
    const rect = event.currentTarget.getBoundingClientRect()
    const nextTime = ((event.clientX - rect.left) / rect.width) * duration.value
    playerStore.setCurrentTime(nextTime)
}

onMounted(() => {
    if (typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(drawWaveform)
        if (canvasRef.value) resizeObserver.observe(canvasRef.value)
    }
    if (typeof IntersectionObserver === 'undefined') {
        visible = true
        void loadPeaks()
        return
    }
    visibilityObserver = new IntersectionObserver(([entry]) => {
        visible = Boolean(entry?.isIntersecting)
        if (visible) void loadPeaks()
        else cancelPeaks()
    }, { rootMargin: '120px' })
    if (canvasRef.value) visibilityObserver.observe(canvasRef.value)
})

watch(normalizedSrc, () => {
    cancelPeaks()
    peaks.value = []
    loadedSrc = null
    drawWaveform()
    void loadPeaks()
})
watch([progress, duration], () => {
    void nextTick(drawWaveform)
})
onBeforeUnmount(() => {
    resizeObserver?.disconnect()
    visibilityObserver?.disconnect()
    cancelPeaks()
})
</script>

<template>
    <div class="chat-voice-message" :class="{ 'is-playing': isPlaying }">
        <AppButton
            type="button"
            variant="primary"
            size="sm"
            icon-only
            :aria-label="isPlaying ? 'Пауза' : 'Воспроизвести'"
            @click="togglePlayback"
        >
            <AppIcon :name="isPlaying ? 'pause' : 'play'" :size="18" />
        </AppButton>
        <div class="chat-voice-message__body">
            <AppButton
                type="button"
                class="chat-voice-message__wave"
                aria-label="Перемотать аудио"
                @click="seek"
            >
                <canvas ref="canvasRef" />
            </AppButton>
            <div class="chat-voice-message__meta">
                <span>{{ fileName }}</span>
                <span>{{ formatTime(currentTime) }} / {{ formatTime(duration) }}</span>
            </div>
        </div>
        <span v-if="error" class="chat-voice-message__error">{{ error }}</span>
    </div>
</template>

<style scoped>
.chat-voice-message {
    --voice-wave-played: var(--interactive-color);
    --voice-wave-idle: color-mix(in srgb, var(--interactive-color) 38%, var(--surface-primary));
    display: flex;
    align-items: center;
    gap: var(--gap-8);
    width: min(360px, calc(72vw / var(--ui-scale, 1)));
    padding: var(--padding-8) var(--padding-10);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--interactive-color);
}

.chat-voice-message audio {
    display: none;
}

.chat-voice-message__body {
    min-width: 0;
    flex: 1;
}

.chat-voice-message__wave {
    display: block;
    width: 100%;
    height: 34px;
    padding: 0;
    background: var(--transparent);
    cursor: pointer;
}

.chat-voice-message__wave canvas {
    display: block;
    width: 100%;
    height: 100%;
}

.chat-voice-message__meta {
    display: flex;
    justify-content: space-between;
    gap: var(--gap-8);
    font-size: var(--font-size-10);
    opacity: 0.8;
}

.chat-voice-message__meta span:first-child {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.chat-voice-message__error {
    font-size: var(--font-size-11);
}
</style>
