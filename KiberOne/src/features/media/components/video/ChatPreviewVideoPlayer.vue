<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import VideoViewerControls from '@/features/media/components/video/VideoViewerControls.vue'
import { useVideoState } from '@/features/media/composables/useVideoState.js'
import { normalizeVideoQuality, appendVideoQuality } from './videoQualityUtils.js'

const props = defineProps({
    source: {
        type: String,
        default: ''
    },
    title: {
        type: String,
        default: ''
    },
    mimeType: {
        type: String,
        default: 'video/mp4'
    },
    onFullscreen: {
        type: Function,
        default: null
    },
    onClose: {
        type: Function,
        default: null
    }
})

const emit = defineEmits(['activity', 'mini-change'])

const playerRef = ref(null)
const videoRef = ref(null)
const bufferedSec = ref(0)
const controlsPinned = ref(false)
const miniMode = ref(false)
const fullscreenActive = ref(false)
const speedSelectOpen = ref(false)
const speedSelectFocused = ref(false)
const qualitySelectOpen = ref(false)
const qualitySelectFocused = ref(false)
const selectedQuality = ref('auto')

const {
    state: videoState,
    syncFromNode,
    handleMetaLoaded,
    handleTimeUpdate,
    handlePlay,
    handlePause,
    handleEnded,
    togglePlayback,
    seek,
    setVolume,
    toggleMute,
    setSpeed,
    beginInputHold,
    endInputHold,
    resetPlaybackState,
    pause
} = useVideoState(videoRef)

const speedOptions = Object.freeze([
    { value: 0.5, label: '0.5x' },
    { value: 0.75, label: '0.75x' },
    { value: 1, label: '1x' },
    { value: 1.25, label: '1.25x' },
    { value: 1.5, label: '1.5x' },
    { value: 2, label: '2x' }
])

const qualityOptions = Object.freeze([
    { value: 'auto', label: 'Авто' },
    { value: 'full', label: 'Оригинал' },
    { value: '1080', label: '1080p' },
    { value: '720', label: '720p' },
    { value: '480', label: '480p' },
    { value: '360', label: '360p' }
])

const safeDurationSec = computed(() => Math.max(0, Number(videoState.duration || 0)))
const safeCurrentSec = computed(() =>
    Math.max(0, Math.min(Number(videoState.currentTime || 0), safeDurationSec.value))
)
const mediaKey = computed(() => `chat-preview-video:${props.title || 'file'}:${props.source || ''}`)
const hiddenChrome = computed(() => false)
const playLabel = computed(() => (videoState.isPlaying ? 'Пауза' : 'Воспроизвести'))
const muteLabel = computed(() => (videoState.muted ? 'Включить звук' : 'Выключить звук'))
const fullscreenLabel = computed(() =>
    fullscreenActive.value ? 'Выйти из полноэкранного режима' : 'Во весь экран'
)
const miniLabel = computed(() => (miniMode.value ? 'Развернуть плеер' : 'Свернуть в мини-плеер'))
const qualityHint = computed(() => {
    const option = qualityOptions.find((item) => item.value === selectedQuality.value)
    return option?.label ? `Качество: ${option.label}` : 'Качество видео'
})
const activeVideoSource = computed(() => appendVideoQuality(props.source, selectedQuality.value))

function touchActivity() {
    emit('activity')
}

function resolveBufferedEnd(node) {
    if (!(node instanceof HTMLVideoElement) || !node.buffered?.length) return 0

    const current = Math.max(0, Number(node.currentTime || 0))
    let lastBufferedEnd = 0

    for (let index = 0; index < node.buffered.length; index += 1) {
        const start = Math.max(0, Number(node.buffered.start(index) || 0))
        const end = Math.max(0, Number(node.buffered.end(index) || 0))
        lastBufferedEnd = Math.max(lastBufferedEnd, end)
        if (current >= start && current <= end) return end
    }

    return lastBufferedEnd
}

function updateBuffered() {
    const bufferedEnd = resolveBufferedEnd(videoRef.value)
    bufferedSec.value =
        safeDurationSec.value > 0 ? Math.min(bufferedEnd, safeDurationSec.value) : bufferedEnd
}

function onLoadedMetadata() {
    handleMetaLoaded()
    syncFromNode()
    updateBuffered()
    touchActivity()
}

function onTimeUpdate() {
    handleTimeUpdate()
    updateBuffered()
}

function onProgress() {
    updateBuffered()
}

function onPlay() {
    handlePlay()
    touchActivity()
}

function onPause() {
    handlePause()
    touchActivity()
}

function onEnded() {
    handleEnded()
    touchActivity()
}

function formatDuration(value) {
    const total = Math.max(0, Math.floor(Number(value || 0)))
    const hours = Math.floor(total / 3600)
    const minutes = Math.floor((total % 3600) / 60)
    const seconds = total % 60

    if (hours > 0) {
        return `${hours}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`
    }

    return `${minutes}:${String(seconds).padStart(2, '0')}`
}

function handlePlaybackToggle() {
    touchActivity()
    togglePlayback()
}

function handleSeek(value) {
    touchActivity()
    seek(value)
}

function handleVolume(value) {
    touchActivity()
    setVolume(value)
}

function handleMute() {
    touchActivity()
    toggleMute()
}

function handleSpeed(value) {
    touchActivity()
    setSpeed(value)
}

function handleQuality(value) {
    const nextQuality = normalizeVideoQuality(value)
    if (selectedQuality.value === nextQuality) {
        touchActivity()
        return
    }

    const node = videoRef.value
    const currentTime =
        node instanceof HTMLVideoElement
            ? Math.max(0, Number(node.currentTime || 0))
            : safeCurrentSec.value
    const shouldResume =
        node instanceof HTMLVideoElement ? !node.paused && !node.ended : videoState.isPlaying

    selectedQuality.value = nextQuality
    touchActivity()

    nextTick(() => {
        const video = videoRef.value
        if (!(video instanceof HTMLVideoElement)) return
        const restorePlayback = () => {
            try {
                if (currentTime > 0 && Number.isFinite(currentTime)) {
                    video.currentTime = Math.min(
                        currentTime,
                        Math.max(currentTime, Number(video.duration || currentTime))
                    )
                }
            } catch {
                // Ignore delayed seek errors on metadata reload.
            }
            video.volume = videoState.volume
            video.muted = videoState.muted
            video.playbackRate = videoState.speed
            syncFromNode()
            if (shouldResume) {
                video.play?.().catch(() => {})
            }
        }

        video.pause?.()
        video.load()
        if (video.readyState >= 1) {
            restorePlayback()
        } else {
            video.addEventListener('loadedmetadata', restorePlayback, { once: true })
        }
    })
}

function handleInteractionStart() {
    controlsPinned.value = true
    beginInputHold()
    touchActivity()
}

function handleInteractionEnd() {
    endInputHold()
    window.setTimeout(() => {
        controlsPinned.value = false
        touchActivity()
    }, 160)
}

function toggleMiniMode() {
    miniMode.value = !miniMode.value
    controlsPinned.value = true
    emit('mini-change', miniMode.value)
    touchActivity()
}

function closePlayer() {
    if (typeof props.onClose === 'function') {
        props.onClose()
    }
}

function refreshFullscreenState() {
    fullscreenActive.value = Boolean(document.fullscreenElement || document.webkitFullscreenElement)
}

function requestFullscreen() {
    touchActivity()

    if (document.fullscreenElement || document.webkitFullscreenElement) {
        document.exitFullscreen?.()
        document.webkitExitFullscreen?.()
        return
    }

    const target = playerRef.value
    if (target?.requestFullscreen) {
        target.requestFullscreen().catch(() => {})
        return
    }

    if (typeof props.onFullscreen === 'function') {
        props.onFullscreen()
        window.setTimeout(refreshFullscreenState, 80)
    }
}

function onSpeedSelectOpen() {
    speedSelectOpen.value = true
    controlsPinned.value = true
}

function onSpeedSelectClose() {
    speedSelectOpen.value = false
}

function onSpeedSelectFocusIn() {
    speedSelectFocused.value = true
    controlsPinned.value = true
}

function onSpeedSelectFocusOut() {
    speedSelectFocused.value = false
}

function onQualitySelectOpen() {
    qualitySelectOpen.value = true
    controlsPinned.value = true
}

function onQualitySelectClose() {
    qualitySelectOpen.value = false
}

function onQualitySelectFocusIn() {
    qualitySelectFocused.value = true
    controlsPinned.value = true
}

function onQualitySelectFocusOut() {
    qualitySelectFocused.value = false
}

function resetVideoElement() {
    bufferedSec.value = 0
    resetPlaybackState()
    selectedQuality.value = 'auto'
    nextTick(() => {
        const node = videoRef.value
        if (!(node instanceof HTMLVideoElement)) return
        node.load()
        node.play?.().catch(() => {})
    })
}

watch(() => props.source, resetVideoElement)
watch(miniMode, (value) => emit('mini-change', value), { immediate: true })

onMounted(() => {
    document.addEventListener('fullscreenchange', refreshFullscreenState)
    document.addEventListener('webkitfullscreenchange', refreshFullscreenState)
    refreshFullscreenState()
})

onBeforeUnmount(() => {
    pause()
    emit('mini-change', false)
    document.removeEventListener('fullscreenchange', refreshFullscreenState)
    document.removeEventListener('webkitfullscreenchange', refreshFullscreenState)
})
</script>

<template>
    <section
        ref="playerRef"
        class="chat-video-player"
        :class="{
            'is-mini': miniMode,
            'is-controls-hidden': hiddenChrome,
            'is-playing': videoState.isPlaying,
            'is-fullscreen': fullscreenActive
        }"
        @mousemove="touchActivity"
        @pointermove="touchActivity"
        @touchstart="touchActivity"
    >
        <div class="chat-video-player__stage" @dblclick.stop.prevent="requestFullscreen">
            <video
                ref="videoRef"
                class="chat-video-player__video"
                autoplay
                playsinline
                preload="auto"
                disablepictureinpicture
                x-webkit-airplay="deny"
                controlslist="nodownload noplaybackrate noremoteplayback nofullscreen"
                @click.stop="handlePlaybackToggle"
                @loadedmetadata="onLoadedMetadata"
                @loadeddata="onLoadedMetadata"
                @canplay="syncFromNode"
                @progress="onProgress"
                @timeupdate="onTimeUpdate"
                @play="onPlay"
                @pause="onPause"
                @ended="onEnded"
                @dragstart.prevent
                @contextmenu.stop.prevent
                draggable="false"
            >
                <source :src="activeVideoSource" :type="mimeType || 'video/mp4'" />
            </video>

            <AppButton
                v-if="!videoState.started && !videoState.isPlaying"
                type="button"
                variant="primary"
                icon-only
                class="chat-video-player__big-play"
                :aria-label="playLabel"
                @click.stop="handlePlaybackToggle"
            >
                <AppIcon name="play" size="34" color="currentColor" />
            </AppButton>
        </div>

        <div
            class="chat-video-player__chrome f fdc g6"
            @mouseenter="controlsPinned = true"
            @mouseleave="controlsPinned = false"
            @click.stop
        >
            <VideoViewerControls
                timeline-first
                controls-row-class="viewer-video-controls-row viewer-video-controls-row--iconic f faic g6"
                timeline-class="viewer-video-timeline g6"
                time-class="viewer-video-time f faic fjcsb g12"
                timeline-seekbar-class="viewer-video-timeline-slider"
                :is-playing="videoState.isPlaying"
                :current-sec="safeCurrentSec"
                :buffered-sec="bufferedSec"
                :duration-sec="safeDurationSec"
                :muted="videoState.muted"
                :volume="videoState.volume"
                :speed="videoState.speed"
                :timeline-model-value="safeCurrentSec"
                :on-seek="handleSeek"
                :on-toggle-playback="handlePlaybackToggle"
                :on-toggle-mute="handleMute"
                :on-set-volume="handleVolume"
                :on-set-speed="handleSpeed"
                :show-speed="!miniMode"
                :speed-options="speedOptions"
                speed-hint="Скорость"
                :show-quality="!miniMode"
                :quality="selectedQuality"
                :quality-options="qualityOptions"
                :quality-hint="qualityHint"
                quality-label="Качество видео"
                :on-set-quality="handleQuality"
                :source-url="activeVideoSource"
                :preview-source-url="source"
                :media-key="mediaKey"
                :timeline-playback-rate="videoState.speed"
                :timeline-step="0.01"
                :on-interaction-start="handleInteractionStart"
                :on-interaction-end="handleInteractionEnd"
                :on-speed-open="onSpeedSelectOpen"
                :on-speed-close="onSpeedSelectClose"
                :on-speed-focus-in="onSpeedSelectFocusIn"
                :on-speed-focus-out="onSpeedSelectFocusOut"
                :on-quality-open="onQualitySelectOpen"
                :on-quality-close="onQualitySelectClose"
                :on-quality-focus-in="onQualitySelectFocusIn"
                :on-quality-focus-out="onQualitySelectFocusOut"
                :play-label="playLabel"
                :mute-label="muteLabel"
                volume-label="Громкость"
                speed-label="Скорость воспроизведения"
                timeline-aria-label="Позиция видео"
                volume-slider-name="chat-preview-video-volume"
                :volume-bar-count="38"
                :format-duration="formatDuration"
                test-id-prefix="chat-preview-video"
            >
                <template #after>
                    <div class="chat-video-player__caption-actions f faic g6">
                    <AppButton
                        type="button"
                        variant="secondary"
                        size="sm"
                        icon-only
                        class="viewer-icon-btn"
                        :aria-label="miniLabel"
                        :title="miniLabel"
                        :hint-u="miniLabel"
                        @click.stop="toggleMiniMode"
                    >
                        <AppIcon
                            :name="miniMode ? 'audio-expand' : 'audio-collapse'"
                            size="20"
                            color="currentColor"
                        />
                    </AppButton>
                    <AppButton
                        type="button"
                        variant="secondary"
                        size="sm"
                        icon-only
                        class="viewer-icon-btn chat-video-player__fullscreen"
                        :aria-label="fullscreenLabel"
                        :title="fullscreenLabel"
                        :hint-u="fullscreenLabel"
                        @click.stop="requestFullscreen"
                    >
                        <AppIcon name="fullscreen-frame" size="20" color="currentColor" />
                        <span class="fullscreen-cursors chat-video-player__fullscreen-cursors if faic fjcc">
                            <AppIcon
                                :name="
                                    fullscreenActive
                                        ? 'fullscreen-cursors-off'
                                        : 'fullscreen-cursors-on'
                                "
                                size="20"
                                color="currentColor"
                            />
                        </span>
                    </AppButton>
                    <AppButton
                        v-if="miniMode"
                        type="button"
                        variant="secondary"
                        size="sm"
                        icon-only
                        class="viewer-icon-btn chat-video-player__close"
                        aria-label="Закрыть"
                        title="Закрыть"
                        hint-u="Закрыть"
                        @click.stop="closePlayer"
                    >
                        <AppIcon
                            name="close-cross"
                            size="18"
                            color="currentColor"
                        />
                    </AppButton>
                </div>
                </template>
            </VideoViewerControls>
        </div>
    </section>
</template>
<style src="./ChatPreviewVideoPlayer-global.css"></style>
