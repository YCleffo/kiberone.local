<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { normalizeMediaUrl } from '@/shared/media/fileHelpers.js'
import {
    samplePeaksForBars,
    extractPeaksFromAudioBuffer
} from '@/features/media/components/video/modules/AudioPeakProcessor.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'

const props = defineProps({
    src: { type: String, required: true },
    fileName: { type: String, default: 'Голосовое сообщение' }
})

const audioRef = ref(null)
const canvasRef = ref(null)
const isPlaying = ref(false)
const currentTime = ref(0)
const duration = ref(0)
const peaks = ref([])
const error = ref('')
const progress = computed(() => (duration.value ? currentTime.value / duration.value : 0))

let resizeObserver = null
let audioContext = null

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

const loadPeaks = async () => {
    try {
        const response = await fetch(normalizeMediaUrl(props.src))
        if (!response.ok) throw new Error('waveform request failed')
        const AudioContextClass = window.AudioContext || window.webkitAudioContext
        if (!AudioContextClass) return
        audioContext = new AudioContextClass()
        const buffer = await audioContext.decodeAudioData(await response.arrayBuffer())
        peaks.value = extractPeaksFromAudioBuffer(buffer, 240)
    } catch {
        peaks.value = []
    } finally {
        await nextTick()
        drawWaveform()
    }
}

const togglePlayback = async () => {
    const audio = audioRef.value
    if (!audio) return
    try {
        if (audio.paused) await audio.play()
        else audio.pause()
    } catch {
        error.value = 'Не удалось воспроизвести аудио.'
    }
}

const seek = (event) => {
    const audio = audioRef.value
    if (!audio?.duration) return
    const rect = event.currentTarget.getBoundingClientRect()
    audio.currentTime = ((event.clientX - rect.left) / rect.width) * audio.duration
}

const handleTimeUpdate = () => {
    currentTime.value = audioRef.value?.currentTime || 0
    drawWaveform()
}

const handleLoadedMetadata = () => {
    duration.value = audioRef.value?.duration || 0
}

const handlePlay = () => {
    isPlaying.value = true
}
const handlePause = () => {
    isPlaying.value = false
}
const handleEnded = () => {
    isPlaying.value = false
    currentTime.value = 0
}

onMounted(() => {
    loadPeaks()
    resizeObserver = new ResizeObserver(drawWaveform)
    if (canvasRef.value) resizeObserver.observe(canvasRef.value)
})

watch(() => props.src, loadPeaks)
onBeforeUnmount(() => {
    resizeObserver?.disconnect()
    audioContext?.close?.()
})
</script>

<template>
    <div class="chat-voice-message" :class="{ 'is-playing': isPlaying }">
        <audio
            ref="audioRef"
            :src="normalizeMediaUrl(src)"
            preload="metadata"
            @timeupdate="handleTimeUpdate"
            @loadedmetadata="handleLoadedMetadata"
            @play="handlePlay"
            @pause="handlePause"
            @ended="handleEnded"
        />
        <AppButton
            type="button"
            class="chat-voice-message__play"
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
    gap: 8px;
    width: min(360px, calc(72vw / var(--ui-scale, 1)));
    padding: var(--padding-8) var(--padding-10);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--interactive-color);
}

.chat-voice-message audio {
    display: none;
}

.chat-voice-message__play {
    width: 36px;
    height: 36px;
    border-radius: 100%;
    background: var(--main-color);
    color: var(--white);
    display: grid;
    place-items: center;
    flex: 0 0 36px;
    cursor: pointer;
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
    gap: 8px;
    font-size: 10px;
    opacity: 0.8;
}

.chat-voice-message__meta span:first-child {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.chat-voice-message__error {
    font-size: 11px;
}
</style>
