<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import VideoViewerControls from '@/features/media/components/video/VideoViewerControls.vue'
import { useVideoState } from '@/features/media/composables/useVideoState.js'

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
    controlsHidden: {
        type: Boolean,
        default: false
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
const controlsLocked = computed(
    () =>
        controlsPinned.value ||
        speedSelectOpen.value ||
        speedSelectFocused.value ||
        qualitySelectOpen.value ||
        qualitySelectFocused.value
)
const hiddenChrome = computed(
    () =>
        !miniMode.value &&
        Boolean(props.controlsHidden) &&
        !controlsLocked.value &&
        videoState.isPlaying
)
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

function normalizeQualityValue(value) {
    const normalized = String(value || 'auto')
        .trim()
        .toLowerCase()
    if (normalized === 'source' || normalized === 'original' || normalized === 'full') return 'full'
    if (
        normalized === '1080' ||
        normalized === '720' ||
        normalized === '480' ||
        normalized === '360'
    )
        return normalized
    return 'auto'
}

function appendVideoQuality(url, quality) {
    const rawUrl = String(url || '').trim()
    if (!rawUrl) return ''

    const normalizedQuality = normalizeQualityValue(quality)
    try {
        const parsed = new URL(
            rawUrl,
            typeof window !== 'undefined' ? window.location.origin : 'http://localhost'
        )
        parsed.searchParams.delete('vq')
        parsed.searchParams.delete('video_quality')
        if (normalizedQuality !== 'auto' && normalizedQuality !== 'full') {
            parsed.searchParams.set('vq', normalizedQuality)
        }
        return parsed.toString()
    } catch {
        const [path, hash = ''] = rawUrl.split('#')
        const [basePath, search = ''] = path.split('?')
        const params = new URLSearchParams(search)
        params.delete('vq')
        params.delete('video_quality')
        if (normalizedQuality !== 'auto' && normalizedQuality !== 'full') {
            params.set('vq', normalizedQuality)
        }
        const query = params.toString()
        return `${basePath}${query ? `?${query}` : ''}${hash ? `#${hash}` : ''}`
    }
}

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
    const nextQuality = normalizeQualityValue(value)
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
                class="chat-video-player__big-play f faic fjcc"
                :aria-label="playLabel"
                @click.stop="handlePlaybackToggle"
            >
                <AppIcon name="play" size="34" color="currentColor" />
            </AppButton>
        </div>

        <div
            class="chat-video-player__chrome f fdc g12"
            @mouseenter="controlsPinned = true"
            @mouseleave="controlsPinned = false"
            @click.stop
        >
            <div class="chat-video-player__caption f fjcsb faic g12">
                <span class="chat-video-player__name text-ellipsis" :title="title">{{
                    title
                }}</span>
                <div class="chat-video-player__caption-actions f faic g6">
                    <AppButton
                        type="button"
                        class="viewer-icon-btn f faic fjcc"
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
                        class="viewer-icon-btn chat-video-player__fullscreen f faic fjcc"
                        :aria-label="fullscreenLabel"
                        :title="fullscreenLabel"
                        :hint-u="fullscreenLabel"
                        @click.stop="requestFullscreen"
                    >
                        <AppIcon name="fullscreen-frame" size="20" color="currentColor" />
                        <span class="fullscreen-cursors chat-video-player__fullscreen-cursors">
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
                        class="viewer-icon-btn chat-video-player__close f faic fjcc"
                        aria-label="Закрыть"
                        title="Закрыть"
                        hint-u="Закрыть"
                        @click.stop="closePlayer"
                    >
                        <AppIcon
                            name="close-cross"
                            size="18"
                            color="currentColor"
                            viewBox="0 0 36 36"
                        />
                    </AppButton>
                </div>
            </div>

            <VideoViewerControls
                timeline-first
                controls-row-class="viewer-video-controls-row viewer-video-controls-row--iconic"
                timeline-class="viewer-video-timeline"
                time-class="viewer-video-time"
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
            />
        </div>
    </section>
</template>
<style>
.chat-video-player {
    --cpv-bg: var(--white__gray);
    --cpv-bg-soft: var(--transparent__gray);
    --cpv-bg-soft-2: var(--blue__white-mutted-1);
    --video-range-played-color: var(--interactive-color);
    --video-range-unplayed-color: var(--blue__white-mutted-2);
    --video-range-buffered-color: var(--blue__white-mutted-3);
    --video-range-thumb-color: var(--interactive-color);
    --video-range-thumb-border-color: var(--white__gray);
    --video-range-hover-line-color: var(--interactive-color);
    --cpv-text: var(--blue__white);
    --cpv-muted: var(--blue__white-mutted-6);
    --cpv-accent: var(--main-color);
    --cpv-accent-soft: var(--main-color-mutted-1);
    --cpv-stage: var(--black-solid);
    --cpv-radius: var(--border-radius-30, 30px);
    position: relative;
    width: min(92vw, 1280px);
    height: min(82dvh, 820px);
    min-height: min(420px, 70dvh);
    overflow: hidden;
    display: block;
    background: var(--cpv-bg);
    color: var(--cpv-text);
    border-radius: var(--cpv-radius);
    box-shadow:
        0 24px 80px var(--black-mutted-4),
        0 0 0 2px var(--main-color-mutted-1) inset;
    isolation: isolate;
    transition:
        width var(--motion-duration-standard) var(--motion-ease-standard),
        height var(--motion-duration-standard) var(--motion-ease-standard),
        transform var(--motion-duration-standard) var(--motion-ease-standard),
        box-shadow var(--motion-duration-standard) var(--motion-ease-standard),
        border-radius var(--motion-duration-standard) var(--motion-ease-standard);
}

.chat-video-player.is-mini {
    position: fixed;
    right: 24px;
    bottom: 24px;
    z-index: 2147483200;
    width: min(430px, 90vw);
    height: min(310px, 72dvh);
    min-height: 248px;
    overflow: visible;
    background: var(--transparent);
    border-radius: var(--border-radius-24, 24px);
    pointer-events: auto;
    box-shadow: none;
}

.chat-video-player:fullscreen,
.chat-video-player:-webkit-full-screen {
    width: 100vw;
    height: 100dvh;
    min-height: 100dvh;
    border-radius: var(--border-radius-0);
}

.chat-video-player__stage {
    position: absolute;
    inset: 0;
    z-index: 1;
    display: grid;
    place-items: center;
    overflow: hidden;
    background: var(--cpv-stage);
}

.chat-video-player__video {
    position: relative;
    z-index: 1;
    display: block;
    width: 100%;
    height: 100%;
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
    background: var(--cpv-stage);
    outline: none;
    cursor: pointer;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.chat-video-player__video::-webkit-media-controls,
.chat-video-player__video::-webkit-media-controls-enclosure,
.chat-video-player__video::-webkit-media-controls-panel,
.chat-video-player__video::-webkit-media-controls-play-button,
.chat-video-player__video::-webkit-media-controls-timeline,
.chat-video-player__video::-webkit-media-controls-current-time-display,
.chat-video-player__video::-webkit-media-controls-time-remaining-display,
.chat-video-player__video::-webkit-media-controls-volume-slider,
.chat-video-player__video::-webkit-media-controls-mute-button,
.chat-video-player__video::-webkit-media-controls-fullscreen-button,
.chat-video-player__video::-webkit-media-controls-overlay-play-button {
    display: none !important;
    opacity: 0 !important;
    pointer-events: none !important;
}

.chat-video-player__big-play {
    position: absolute;
    left: 50%;
    top: 50%;
    z-index: 4;
    all: unset;
    box-sizing: border-box;
    width: 88px;
    height: 88px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--border-radius-50, 50%);
    background: var(--cpv-bg);
    color: var(--cpv-accent);
    cursor: pointer;
    transform: translate(-50%, -50%);
    box-shadow:
        0 18px 42px var(--black-mutted-3),
        0 0 0 2px var(--main-color-mutted-2) inset;

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(14px);
    }

    transition:
        transform var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard),
        background var(--motion-duration-quick) var(--motion-ease-standard);
}

.chat-video-player__big-play:hover {
    transform: translate(-50%, -50%) scale(1.04);
    box-shadow:
        0 22px 54px var(--black-mutted-4),
        0 0 0 2px var(--main-color) inset;
}

.chat-video-player__chrome {
    position: absolute;
    left: 18px;
    right: 18px;
    bottom: 18px;
    z-index: 5;
    padding: var(--padding-12);
    border-radius: var(--border-radius-24, 24px);
    background: var(--surface-primary);
    color: var(--cpv-text);
    box-shadow:
        0 18px 46px var(--black-mutted-3),
        0 0 0 2px var(--main-color-mutted-1) inset;

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(18px);
    }

    transition:
        opacity var(--motion-duration-quick) var(--motion-ease-standard),
        transform var(--motion-duration-quick) var(--motion-ease-standard);
}

.chat-video-player.is-controls-hidden .chat-video-player__chrome {
    opacity: 0;
    transform: translateY(18px);
    pointer-events: none;
}

.chat-video-player.is-mini .chat-video-player__chrome {
    left: 10px;
    right: 10px;
    bottom: 10px;
    padding: var(--padding-12);
    border-radius: var(--border-radius-20, 20px);
}

.chat-video-player__caption {
    min-width: 0;
}

.chat-video-player__name {
    min-width: 0;
    color: var(--cpv-text);
    font-size: 14px;
    font-weight: 700;
    line-height: 1.2;
}

.chat-video-player__caption-actions {
    flex: 0 0 auto;
}

.chat-video-player__jump {
    font-size: 12px;
    font-weight: 800;
    letter-spacing: -0.02em;
}

.chat-video-player__fullscreen {
    position: relative;
}

.chat-video-player__fullscreen-cursors {
    position: absolute;
    inset: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    pointer-events: none;
}

.chat-video-player .viewer-video-timeline {
    display: grid;
    gap: var(--gap-6);
    width: 100%;
    min-width: 0;
}

.chat-video-player .viewer-video-timeline-slider,
.chat-video-player .media-timeline-slider,
.chat-video-player .media-timeline-slider.canvas-range-base,
.chat-video-player .canvas-range-base {
    position: relative;
    display: block;
    width: 100%;
    height: 34px !important;
    min-height: 34px !important;
    max-height: 34px !important;
    overflow: visible;
    flex: 0 0 34px;
    contain: layout style;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    touch-action: none;
}

.chat-video-player .canvas-range-base-canvas {
    position: absolute;
    inset: 0;
    width: 100% !important;
    height: 34px !important;
    min-height: 34px !important;
    max-height: 34px !important;
    display: block;
    pointer-events: none;
}

.chat-video-player .video-range-seekbar-input--proxy {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    margin: 0;
    opacity: 0;
    cursor: pointer;
}

.chat-video-player .video-range-hover-hint,
.chat-video-player .waveform-hover-hint {
    position: absolute;
    bottom: 100%;
    margin-bottom: 8px;
    z-index: 2147483200;
    min-width: 44px;
    padding: var(--padding-6) var(--padding-6);
    border-radius: var(--border-radius-12, 12px);
    background: var(--surface-primary);
    color: var(--blue__white);
    font-size: 11px;
    font-weight: 700;
    line-height: 1;
    text-align: center;
    white-space: nowrap;
    box-shadow:
        0 12px 30px var(--black-mutted-3),
        0 0 0 1px var(--main-color-mutted-2) inset;
    pointer-events: none;
}

.chat-video-player .video-range-hover-preview,
.chat-video-player .video-range-hover-preview-placeholder {
    width: 132px;
    height: 75px;
    margin-bottom: 6px;
    object-fit: cover;
    border-radius: var(--border-radius-12, 12px);
    background: var(--transparent__gray);
    box-shadow: 0 10px 24px var(--black-mutted-3);
}

.chat-video-player .video-range-hover-dot {
    width: 4px;
    height: 4px;
    display: inline-block;
    margin: 0 2px;
    border-radius: var(--border-radius-50, 50%);
    background: currentColor;
    opacity: 0.72;
}

.chat-video-player .video-range-chapters {
    position: absolute;
    left: 0;
    right: 0;
    top: 0;
    bottom: 0;
    pointer-events: none;
}

.chat-video-player .video-range-chapter-label {
    position: absolute;
    top: 3px;
    bottom: 3px;
    width: 1px;
    color: var(--cpv-muted);
}

.chat-video-player .video-range-chapter-text {
    display: none;
}

.chat-video-player .viewer-video-time {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--gap-12);
    color: var(--cpv-muted);
    font-size: 12px;
    line-height: 1;
    font-variant-numeric: tabular-nums;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.chat-video-player .viewer-video-controls-row {
    display: flex;
    align-items: center;
    gap: var(--gap-12);
    min-width: 0;
}

.chat-video-player .viewer-video-controls-row--iconic {
    flex-wrap: nowrap;
}

.chat-video-player .viewer-icon-btn {
    all: unset;
    box-sizing: border-box;
    width: 38px;
    height: 38px;
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--border-radius-12, 12px);
    background: var(--cpv-bg-soft);
    color: var(--cpv-text);
    cursor: pointer;
    box-shadow:
        0 10px 24px var(--black-mutted-1),
        0 0 0 1px var(--main-color-mutted-2) inset;
    transition:
        background var(--motion-duration-quick) var(--motion-ease-standard),
        color var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard);
}

.chat-video-player .viewer-icon-btn:hover,
.chat-video-player .viewer-icon-btn.is-active {
    background: var(--cpv-accent);
    color: var(--white);
    box-shadow:
        0 14px 30px var(--main-color-mutted-3),
        0 0 0 1px var(--main-color) inset;
}

.chat-video-player .viewer-icon-btn svg,
.chat-video-player .viewer-icon-btn .icon {
    width: 20px;
    height: 20px;
    display: block;
}

.chat-video-player .tone-slider,
.chat-video-player .tone-slider.generated-volume-inline {
    --tone-rail-inset-x: 10px;
    --tone-rail-inset-y: 6px;
    --tone-bar-gap: 1px;
    --tone-canvas-bar-width: 1.25px;
    --tone-canvas-bar-gap: 1px;
    --slider-bar-unplayed: var(--blue__white-mutted-2);
    --slider-bar-played: var(--main-color);
    --slider-bar-glow: var(--main-color);
    --tone-canvas-bar-unplayed: var(--slider-bar-unplayed);
    --tone-canvas-bar-played: var(--slider-bar-played);
    --tone-canvas-bar-glow: var(--slider-bar-glow);
    position: relative;
    width: 130px;
    height: 38px;
    min-width: 96px;
    max-width: 16vw;
    min-height: 38px;
    flex: 0 1 130px;
    padding: var(--tone-rail-inset-y) var(--tone-rail-inset-x);
    border-radius: var(--border-radius-12, 12px);
    background: var(--cpv-bg-soft);
    box-shadow: 0 0 0 1px var(--main-color-mutted-2) inset;
    cursor: pointer;
}

.chat-video-player .tone-slider-canvas {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    display: block;
    pointer-events: none;
}

.chat-video-player .tone-slider-playhead {
    position: absolute;
    top: var(--tone-rail-inset-y);
    bottom: var(--tone-rail-inset-y);
    left: 0;
    width: 2px;
    border-radius: var(--border-radius-50, 999px);
    background: var(--cpv-accent);
    box-shadow:
        0 0 0 1px var(--main-color-mutted-2),
        0 0 14px var(--main-color-mutted-3);
    transform: translateX(-50%);
    pointer-events: none;
}

.chat-video-player .tone-slider-value-hint {
    position: absolute;
    bottom: 100%;
    margin-bottom: 7px;
    left: 0;
    min-width: 42px;
    padding: var(--padding-6) var(--padding-6);
    border-radius: var(--border-radius-50, 999px);
    background: var(--surface-primary);
    color: var(--blue__white);
    font-size: 11px;
    font-variant-numeric: tabular-nums;
    line-height: 1.1;
    text-align: center;
    white-space: nowrap;
    opacity: 0;
    visibility: hidden;
    transform: translate(-50%, 4px);
    box-shadow:
        0 12px 30px var(--black-mutted-3),
        0 0 0 1px var(--main-color-mutted-2) inset;
    pointer-events: none;
    transition:
        opacity var(--motion-duration-fast) var(--motion-ease-standard),
        transform var(--motion-duration-fast) var(--motion-ease-standard),
        visibility var(--motion-delay-none) var(--motion-ease-linear) var(--motion-duration-fast);
    z-index: 2147483200;
}

.chat-video-player
    .tone-slider.tone-slider--hint-enabled:is(:hover, :focus-visible, .is-dragging)
    .tone-slider-value-hint {
    opacity: 1;
    visibility: visible;
    transform: translate(-50%, 0);
    transition-delay: var(--motion-delay-none);
}

.chat-video-player .viewer-video-speed-select {
    width: 104px;
    min-width: 104px;
    flex: 0 0 104px;
}

.chat-video-player .viewer-video-speed-select .app-select {
    width: 100% !important;
    min-width: 0 !important;
}

.chat-video-player .viewer-video-speed-select .app-select-trigger {
    height: 38px;
    min-height: 38px;
    padding: 0 var(--padding-12);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--gap-6);
    border-radius: var(--border-radius-12, 12px);
    background: var(--cpv-bg-soft);
    color: var(--cpv-text);
    box-shadow:
        0 10px 24px var(--black-mutted-1),
        0 0 0 1px var(--main-color-mutted-2) inset;
    cursor: pointer;
    transition:
        background var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard),
        transform var(--motion-duration-quick) var(--motion-ease-standard);
}

.chat-video-player .viewer-video-speed-select .app-select-trigger:hover,
.chat-video-player .viewer-video-speed-select .app-select.is-open .app-select-trigger {
    background: var(--cpv-accent);
    color: var(--white);
    box-shadow:
        0 14px 30px var(--main-color-mutted-3),
        0 0 0 1px var(--main-color) inset;
}

.chat-video-player .viewer-video-speed-select .app-select-single {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12px;
    font-weight: 800;
    line-height: 1;
}

.chat-video-player .viewer-video-speed-select .app-select-actions {
    display: inline-flex;
    align-items: center;
    flex: 0 0 auto;
}

.chat-video-player .viewer-video-speed-select .app-select-arrow {
    width: 14px;
    height: 14px;
    display: inline-flex;
    color: currentColor;
    opacity: 0.72;
}

.app-select-dropdown {
    position: fixed;
    z-index: 2147483200;
    overflow: hidden;
    border-radius: var(--border-radius-12, 12px);
    background: var(--surface-primary);
    color: var(--blue__white);
    box-shadow:
        0 18px 46px var(--black-mutted-3),
        0 0 0 1px var(--main-color-mutted-2) inset;

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(18px);
    }

    transform-origin: top center;
}

.app-select-list {
    list-style: none;
    margin: 0;
    padding: var(--padding-6);
    overflow-y: auto;
}

.app-select-option,
.app-select-message {
    position: relative;
    padding: var(--padding-12) var(--padding-24) var(--padding-12) var(--padding-12);
    border-radius: var(--border-radius-10, 10px);
    color: currentColor;
    font-size: 13px;
    font-weight: 700;
    line-height: 1;
    cursor: pointer;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    transition:
        background var(--motion-duration-fast) var(--motion-ease-standard),
        color var(--motion-duration-fast) var(--motion-ease-standard),
        transform var(--motion-duration-fast) var(--motion-ease-standard);
}

.app-select-option.is-highlighted,
.app-select-option:not(.is-disabled):hover,
.app-select-option.is-selected {
    background: var(--main-color);
    color: var(--white);
}

.app-select-option-check {
    position: absolute;
    right: 9px;
    top: 50%;
    width: 14px;
    height: 14px;
    display: inline-grid;
    place-items: center;
    transform: translateY(-50%);
    color: currentColor;
}

.app-select-option-check svg {
    width: 14px;
    height: 14px;
}

.chat-video-player.is-mini .chat-video-player__name {
    display: none;
}

.chat-video-player.is-mini .chat-video-player__caption {
    justify-content: flex-end;
    margin-bottom: -2px;
}

.chat-video-player.is-mini .viewer-video-controls-row {
    gap: var(--gap-6);
}

.chat-video-player.is-mini .viewer-icon-btn {
    width: 32px;
    height: 32px;
    border-radius: var(--border-radius-10, 10px);
}

.chat-video-player.is-mini .tone-slider.generated-volume-inline {
    width: 100px;
    min-width: 78px;
    flex: 1 1 100px;
}

.chat-video-player.is-mini .chat-video-player__stage {
    inset: 0 0 104px 0;
    border-radius: var(--border-radius-24, 24px) var(--border-radius-24, 24px)
        var(--border-radius-14, 14px) var(--border-radius-14, 14px);
    box-shadow: 0 18px 44px var(--black-mutted-4);
}

.chat-video-player.is-mini .chat-video-player__chrome {
    left: 0;
    right: 0;
    bottom: 0;
    padding: var(--padding-12);
    overflow: visible;
    border-radius: var(--border-radius-20, 20px);
    background: var(--surface-primary);
    box-shadow:
        0 18px 46px var(--black-mutted-3),
        0 0 0 1px var(--main-color-mutted-1) inset;
}

.chat-video-player.is-mini .chat-video-player__video {
    background: var(--black-solid);
}

.chat-video-player.is-mini .viewer-video-timeline,
.chat-video-player.is-mini .viewer-video-timeline-slider,
.chat-video-player.is-mini .media-timeline-slider,
.chat-video-player.is-mini .canvas-range-base {
    overflow: visible;
}

.chat-video-player.is-mini .video-range-hover-hint {
    bottom: 100%;
    margin-bottom: 12px;
    z-index: 2147483600;
}

.chat-video-player .video-range-hover-preview-loading {
    position: absolute;
    inset: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--border-radius-12, 12px);
    background: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: 0 10px 24px var(--black-mutted-2);
}

.chat-video-player .fullscreen-btn {
    position: relative !important;
    overflow: hidden;
}

.chat-video-player .fullscreen-btn .fullscreen-cursors,
.chat-video-player .fullscreen-btn .chat-video-player__fullscreen-cursors {
    position: absolute !important;
    inset: 0 !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 100% !important;
    height: 100% !important;
    transform: none !important;
    pointer-events: none !important;
}

.chat-video-player .fullscreen-btn .fullscreen-cursors .icon,
.chat-video-player .fullscreen-btn .chat-video-player__fullscreen-cursors .icon {
    position: static !important;
    width: 20px !important;
    height: 20px !important;
    transform: none !important;
}

.chat-video-player .viewer-icon-btn[hint-u],
.chat-video-player .app-select-trigger[hint-u],
.chat-video-player .media-timeline-slider[hint-u] {
    z-index: 2147483300;
}

@media all and (max-width: 900px) {
    .chat-video-player {
        width: 96vw;
        height: 82dvh;
        min-height: min(360px, 70dvh);
        border-radius: var(--border-radius-24, 24px);
    }

    .chat-video-player__chrome {
        left: 10px;
        right: 10px;
        bottom: 10px;
        padding: var(--padding-12);
        border-radius: var(--border-radius-20, 20px);
    }

    .chat-video-player .viewer-video-controls-row {
        gap: var(--gap-6);
    }

    .chat-video-player .viewer-icon-btn {
        width: 34px;
        height: 34px;
        border-radius: var(--border-radius-12, 12px);
    }

    .chat-video-player .tone-slider.generated-volume-inline,
    .chat-video-player .viewer-video-speed-select {
        display: none;
    }
}

.chat-video-player {
    --video-range-unplayed-color: var(--white__gray);
    --video-range-buffered-color: var(--blue__white-mutted-2);
    --video-range-playback-color: var(--blue__white-mutted-3);
    --video-range-thumb-border-color: var(--white__gray);
}

.chat-video-player:fullscreen .chat-video-player__video,
.chat-video-player:-webkit-full-screen .chat-video-player__video {
    width: 100vw;
    height: 100dvh;
    object-fit: cover;
}

.chat-video-player .viewer-video-time,
.chat-video-player .viewer-video-time span {
    color: var(--blue__white) !important;
    opacity: 1 !important;
    text-shadow: none !important;
}

.chat-video-player .viewer-icon-btn:hover,
.chat-video-player .viewer-icon-btn.is-active,
.chat-video-player .viewer-video-speed-select .app-select-trigger:hover,
.chat-video-player .viewer-video-speed-select .app-select.is-open .app-select-trigger {
    box-shadow: 0 0 0 1px var(--main-color-mutted-2) inset !important;
    transform: none !important;
    background: var(--cpv-bg-soft) !important;
    color: var(--cpv-text) !important;
}

.chat-video-player .chat-video-player__fullscreen {
    position: relative !important;
    overflow: hidden !important;
}

.chat-video-player .chat-video-player__fullscreen > .icon:first-child,
.chat-video-player .chat-video-player__fullscreen > svg:first-child {
    position: absolute !important;
    inset: 50% auto auto 50% !important;
    transform: translate(-50%, -50%) !important;
}

.chat-video-player .chat-video-player__fullscreen-cursors {
    position: absolute !important;
    inset: 0 !important;
    width: 100% !important;
    height: 100% !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    transform: none !important;
    pointer-events: none !important;
}

.chat-video-player .chat-video-player__fullscreen-cursors .icon,
.chat-video-player .chat-video-player__fullscreen-cursors svg {
    position: static !important;
    width: 20px !important;
    height: 20px !important;
    transform: none !important;
}

.chat-video-player .video-range-hover-hint {
    z-index: 2147483640;
    padding: var(--padding-6);
    background: var(--surface-primary);
    color: var(--blue__white);
    box-shadow: 0 14px 34px var(--black-mutted-3);
}

.chat-video-player .video-range-hover-preview,
.chat-video-player .video-range-hover-preview-placeholder {
    display: block;
    width: 154px;
    height: 86px;
    overflow: hidden;
    object-fit: cover;
    background: var(--black-solid);
    border-radius: var(--border-radius-12, 12px);
    box-shadow: 0 12px 28px var(--black-mutted-3);
}

.chat-video-player .video-range-hover-preview-placeholder {
    background: var(--transparent__gray);
}

.chat-video-player .media-timeline-slider,
.chat-video-player .canvas-range-base {
    --video-range-unplayed-color: var(--white__gray);
    --video-range-playback-color: var(--blue__white-mutted-3);
}

.chat-video-player .media-timeline-slider,
.chat-video-player .media-timeline-slider.canvas-range-base,
.chat-video-player .viewer-video-timeline,
.chat-video-player .viewer-video-timeline-slider {
    overflow: visible !important;
    contain: layout style !important;
}

.chat-video-player .video-range-hover-hint,
.chat-video-player .waveform-hover-hint {
    z-index: 2147483600 !important;
    opacity: 1 !important;
    visibility: visible !important;
    pointer-events: none !important;
}
</style>
