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
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'

const props = defineProps({
    src: { type: String, required: true },
    fileName: { type: String, default: 'Голосовое сообщение' }
})

const playerStore = useChatGlobalAudioStore()
const canvasRef = ref(null)
const peaks = ref([])
const decodedDuration = ref(0)
const normalizedSrc = computed(() => normalizeMediaUrl(props.src))
const trackId = computed(() => `voice:${normalizedSrc.value}`)
const isActive = computed(() => playerStore.isVisible && playerStore.trackId === trackId.value)
const isPlaying = computed(() => isActive.value && Boolean(playerStore.isPlaying))
const currentTime = computed(() => (isActive.value ? Number(playerStore.currentTime || 0) : 0))
const duration = computed(() =>
    isActive.value && playerStore.duration > 0 ? playerStore.duration : decodedDuration.value
)
const progress = computed(() => {
    const request = playerStore.seekRequest
    if (isActive.value && request?.trackId === trackId.value) return request.fraction
    return duration.value ? Math.min(1, currentTime.value / duration.value) : 0
})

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
    const pixelWidth = Math.round(width * ratio)
    const pixelHeight = Math.round(height * ratio)
    if (canvas.width !== pixelWidth) canvas.width = pixelWidth
    if (canvas.height !== pixelHeight) canvas.height = pixelHeight
    const ctx = canvas.getContext('2d')
    if (!ctx) return
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0)
    ctx.clearRect(0, 0, width, height)

    const barCount = Math.max(1, Math.floor(width / 3))
    const values = peaks.value.length
        ? samplePeaksForBars(peaks.value, barCount)
        : Array(barCount).fill(0)
    const barGap = Math.min(2, width / barCount - 1)
    const barWidth = (width - (values.length - 1) * barGap) / values.length
    const playedWidth = width * progress.value
    const styles = getComputedStyle(canvas)
    const waveColor =
        styles.getPropertyValue('--interactive-color').trim() ||
        styles.getPropertyValue('--main-color').trim() ||
        'currentColor'
    ctx.save()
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
            peaks.value = result?.peaks || []
            decodedDuration.value = result?.duration || 0
            if (isActive.value && !playerStore.duration && decodedDuration.value) {
                playerStore.setDuration(decodedDuration.value)
            }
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
    playerStore.toggleTrack({
        id: trackId.value,
        src: normalizedSrc.value,
        fileName: props.fileName,
        duration: decodedDuration.value
    })
}

const seek = (value) => {
    playerStore.requestSeekFraction(Number(value) / 100, {
        id: trackId.value,
        src: normalizedSrc.value,
        fileName: props.fileName,
        duration: decodedDuration.value
    })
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
    decodedDuration.value = 0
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
    <div class="chat-voice-message f faic g6" :class="{ 'is-playing': isPlaying }">
        <AppButton
            type="button"
            variant="primary"
            size="sm"
            icon-only
            :aria-label="isPlaying ? 'Пауза' : 'Воспроизвести'"
            @click="togglePlayback"
        >
            <AppIcon :name="isPlaying ? 'pause' : 'play'" :size="16" />
        </AppButton>
        <div class="chat-voice-message__body">
            <div
                class="chat-voice-message__wave"
                @mousedown.stop
                @touchstart.stop
                @touchmove.stop
                @touchend.stop
                @touchcancel.stop
            >
                <canvas ref="canvasRef" aria-hidden="true" />
                <AppSlider
                    class="chat-voice-message__seek"
                    :model-value="progress * 100"
                    :min="0"
                    :max="100"
                    :step="0.1"
                    :aria-label="`Перемотать аудио: ${formatTime(currentTime)} / ${formatTime(duration)}`"
                    :aria-valuetext="duration ? formatTime(progress * duration) : `${Math.round(progress * 100)}%`"
                    @update:model-value="seek"
                />
            </div>
        </div>
    </div>
</template>

<style scoped>
.chat-voice-message {
    width: 100%;
    min-width: 0;
    min-height: var(--control-height-medium);
    padding: var(--padding-4) var(--padding-8);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    color: var(--interactive-color);
}

.chat-voice-message .btn.btn--icon-only {
    --icon-button-size: 36px;
}

.chat-voice-message__body {
    min-width: 0;
    flex: 1;
}

.chat-voice-message__wave {
    position: relative;
    display: block;
    width: 100%;
    height: 30px;
    padding: 0;
    background: var(--transparent);
    cursor: pointer;
    touch-action: none;
}

.chat-voice-message__wave canvas {
    display: block;
    width: 100%;
    height: 100%;
}

.chat-voice-message__seek {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    margin: 0;
    opacity: 0;
    touch-action: none;
}

.chat-voice-message__wave:has(.chat-voice-message__seek:focus-visible) {
    outline: 2px solid var(--focus-ring-color);
    border-radius: var(--ui-radius);
}
</style>
