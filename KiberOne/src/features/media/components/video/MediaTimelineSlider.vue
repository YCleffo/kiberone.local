<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'

import CanvasRangeBase from '@/shared/ui/controls/CanvasRangeBase.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'
import { clampNumber, clampUnit } from '@/shared/lib/math/number.js'
import { formatClock, normalizeUnitArray } from '@/shared/ui/controls/lib/canvasSlider.js'

// Renderers & Modules
import { resolveTimelinePalette } from './renderers/TimelinePalette'
import { drawClassicTimeline } from './renderers/ClassicRenderer'
import { drawWaveformTimeline } from './renderers/WaveformRenderer'
import { decodePeaksFromSource, samplePeaksForBars } from './modules/AudioPeakProcessor'
import { createTimelinePreviewLoader } from './modules/TimelinePreviewLoader'

// Constants
const KEYBOARD_SEEK_SHORT_DURATION_SECONDS = 3 * 60
const KEYBOARD_SEEK_LONG_DURATION_SECONDS = 15 * 60
const KEYBOARD_SEEK_STEP_SHORT_SECONDS = 2
const KEYBOARD_SEEK_STEP_DEFAULT_SECONDS = 5
const KEYBOARD_SEEK_STEP_LONG_SECONDS = 10
const DECODED_PEAKS_CACHE_MAX_ITEMS = 48
const DECODED_PEAKS_CACHE = new Map()
const TIMELINE_PREVIEW_WIDTH = 132
const TIMELINE_PREVIEW_HEIGHT = 75
const TIMELINE_PREVIEW_CACHE_LIMIT = 72
const TIMELINE_PREVIEW_FRAME_STEP_SEC = 0.2
const TIMELINE_PREVIEW_SEEK_DELAY_MS = 84
const TIMELINE_PREVIEW_MIN_DELTA_SEC = TIMELINE_PREVIEW_FRAME_STEP_SEC
const IS_JSDOM =
    typeof navigator !== 'undefined' && /jsdom/i.test(String(navigator.userAgent || ''))

const props = defineProps({
    modelValue: { type: Number, default: 0 },
    playedValue: { type: Number, default: null },
    bufferedValue: { type: Number, default: null },
    duration: { type: Number, default: 0 },
    sourceUrl: { type: String, default: '' },
    previewSourceUrl: { type: String, default: '' },
    mediaKey: { type: String, default: '' },
    isPlaying: { type: Boolean, default: false },
    playbackRate: { type: Number, default: 1 },
    step: { type: Number, default: 0.005 },
    ariaLabel: { type: String, default: 'Таймлайн медиа' },
    inputId: { type: String, default: '' },
    inputName: { type: String, default: '' },
    disabled: { type: Boolean, default: false },

    // Unified mode and waveform props
    mode: {
        type: String,
        default: 'classic',
        validator: (v) => ['classic', 'waveform'].includes(v)
    },
    peaks: { type: Array, default: () => [] },
    decodeAudioPeaks: { type: Boolean, default: true },
    pageStep: { type: Number, default: 5 },
    resetValue: { type: Number, default: null },
    minVisualBars: { type: Number, default: 180 },
    maxVisualBars: { type: Number, default: 820 },
    hint: { type: String, default: '' },
    timelineLabels: { type: Array, default: () => [] }
})

const emit = defineEmits(['update:modelValue', 'interaction-start', 'interaction-end'])

// --- Shared Computed ---
const safeDurationSec = computed(() => Math.max(0, Number(props.duration || 0)))
const inputDisabled = computed(() => Boolean(props.disabled) || safeDurationSec.value <= 0)
const inputMax = computed(() => (safeDurationSec.value > 0 ? safeDurationSec.value : 1))
const proxyInputId = computed(
    () =>
        props.inputId ||
        `media-timeline-${String(props.mediaKey || 'default').replace(/[^a-zA-Z0-9_-]/g, '-')}`
)
const proxyInputName = computed(() => props.inputName || proxyInputId.value.replace(/-/g, '_'))
const modelValueSec = computed(() => clampNumber(props.modelValue, 0, safeDurationSec.value))
const playedValueSec = computed(() => {
    const raw = Number(props.playedValue)
    if (!Number.isFinite(raw)) return modelValueSec.value
    return clampNumber(raw, 0, safeDurationSec.value)
})
const bufferedValueSec = computed(() => {
    const raw = Number(props.bufferedValue)
    if (!Number.isFinite(raw)) return playedValueSec.value
    return clampNumber(raw, 0, safeDurationSec.value)
})
const isWaveformMode = computed(() => props.mode === 'waveform')

const keyboardSeekStep = computed(() => {
    if (!isWaveformMode.value) return null
    const duration = safeDurationSec.value
    if (duration <= 0) return KEYBOARD_SEEK_STEP_DEFAULT_SECONDS
    if (duration < KEYBOARD_SEEK_SHORT_DURATION_SECONDS) return KEYBOARD_SEEK_STEP_SHORT_SECONDS
    if (duration > KEYBOARD_SEEK_LONG_DURATION_SECONDS) return KEYBOARD_SEEK_STEP_LONG_SECONDS
    return KEYBOARD_SEEK_STEP_DEFAULT_SECONDS
})

const pageStepValue = computed(() => {
    if (!isWaveformMode.value) return props.pageStep
    return Math.max(props.pageStep, keyboardSeekStep.value || 0)
})

// --- Classic Mode Logic (Hover & Previews) ---
const hoverActive = ref(false)
const hoverRatio = ref(0)
const hoverSec = ref(0)
const hoverThumbnailUrl = ref('')
const hoverPreviewLoading = ref(false)
const hoverPreviewVideoRef = ref(null)
const hoverPreviewVideoReady = ref(false)
const paletteRoot = ref(null)
const activePreviewSource = ref('')
const previewFallbackTried = ref(false)
let previewLoader = null
let unsubscribePreviewLoader = null
let lastQueuedPreviewSec = -1

// --- Waveform Mode Logic (Peak Extraction) ---
const extractedPeaks = ref([])
let decodeAbortController = null
let decodeRunId = 0

const normalizedPeaks = computed(() => {
    const source = Array.isArray(props.peaks) ? props.peaks : []
    const numeric = source.map((value) => Number(value)).filter((value) => Number.isFinite(value))
    if (!numeric.length) return []
    const percentScale = numeric.some((value) => Math.abs(value) > 1)
    return normalizeUnitArray(percentScale ? numeric.map((value) => value / 100) : numeric)
})

const resolvedPeaks = computed(() =>
    normalizedPeaks.value.length ? normalizedPeaks.value : extractedPeaks.value
)

function parseTimestampSeconds(value) {
    if (typeof value === 'number' && Number.isFinite(value)) return value
    const raw = String(value || '').trim()
    if (!raw) return NaN
    if (/^\d+(\.\d+)?$/.test(raw)) return Number(raw)
    const match = raw.match(/^(\d{1,2}:)?\d{1,2}:\d{2}(?:\.\d+)?$/)
    if (!match) return NaN
    const parts = raw.split(':').map((part) => Number(part))
    if (parts.some((part) => !Number.isFinite(part))) return NaN
    if (parts.length === 2) return parts[0] * 60 + parts[1]
    return parts[0] * 3600 + parts[1] * 60 + parts[2]
}

const normalizedTimelineLabels = computed(() => {
    const source = Array.isArray(props.timelineLabels) ? props.timelineLabels : []
    const duration = safeDurationSec.value
    if (!source.length || duration <= 0) return []
    const normalized = []
    const seen = new Set()

    for (const entry of source) {
        if (!entry || typeof entry !== 'object') continue
        const timeCandidate =
            entry.time ??
            entry.start ??
            entry.startSec ??
            entry.seconds ??
            entry.timestamp ??
            entry.position ??
            null
        const seconds = parseTimestampSeconds(timeCandidate)
        if (!Number.isFinite(seconds)) continue
        const clampedSeconds = clampNumber(Number(seconds || 0), 0, duration)
        const label = String(entry.label || entry.title || entry.name || '').trim()
        if (!label) continue
        const dedupeKey = `${clampedSeconds.toFixed(3)}:${label.toLowerCase()}`
        if (seen.has(dedupeKey)) continue
        seen.add(dedupeKey)
        normalized.push({
            seconds: clampedSeconds,
            label
        })
    }

    normalized.sort((left, right) => left.seconds - right.seconds)
    return normalized.map((entry, index) => ({
        ...entry,
        id: `timeline-label:${index}:${entry.seconds.toFixed(3)}`,
        ratio: duration > 0 ? clampUnit(entry.seconds / duration) : 0,
        timeLabel: formatClock(entry.seconds)
    }))
})

const visibleTimelineLabels = computed(() => {
    const labels = normalizedTimelineLabels.value
    if (labels.length <= 6) return labels
    const keep = new Map()
    keep.set(labels[0].id, labels[0])
    const step = Math.ceil((labels.length - 1) / 4)
    for (let index = step; index < labels.length - 1; index += step) {
        keep.set(labels[index].id, labels[index])
    }
    keep.set(labels[labels.length - 1].id, labels[labels.length - 1])
    return Array.from(keep.values()).sort((left, right) => left.seconds - right.seconds)
})

// --- Drawing Orchestration ---
function drawTimeline(payload) {
    const {
        ctx,
        trackRect,
        visualRatio,
        hoverActive: isHoverActive,
        hoverRatio: localHoverRatio,
        isDragging,
        interactionScale,
        rootElement,
        width,
        height
    } = payload
    paletteRoot.value = rootElement
    const palette = resolveTimelinePalette(rootElement)

    if (isWaveformMode.value) {
        drawWaveformTimeline({
            ctx,
            width,
            height,
            ratio: visualRatio,
            isHoverActive,
            localHoverRatio,
            palette,
            peaks: resolvedPeaks.value,
            minVisualBars: props.minVisualBars,
            maxVisualBars: props.maxVisualBars,
            samplePeaksFn: samplePeaksForBars
        })
    } else {
        const playbackRatio =
            safeDurationSec.value > 0 ? clampUnit(playedValueSec.value / safeDurationSec.value) : 0
        const bufferedRatio =
            safeDurationSec.value > 0
                ? clampUnit(bufferedValueSec.value / safeDurationSec.value)
                : 0
        drawClassicTimeline({
            ctx,
            trackRect,
            canvasHeight: height,
            ratio: visualRatio,
            playedRatio: playbackRatio,
            bufferedRatio,
            isHoverActive,
            localHoverRatio,
            isDragging,
            interactionScale,
            palette,
            chapterRatios: visibleTimelineLabels.value.map((entry) => entry.ratio)
        })
    }
}

// --- Preview Logic ---
function clearPreviewLoader() {
    if (typeof unsubscribePreviewLoader === 'function') {
        unsubscribePreviewLoader()
        unsubscribePreviewLoader = null
    }
    if (previewLoader && typeof previewLoader.dispose === 'function') {
        previewLoader.dispose()
    }
    previewLoader = null
    hoverPreviewLoading.value = false
}

function ensurePreviewLoader() {
    if (typeof document === 'undefined') return null
    if (!previewLoader) {
        previewLoader = createTimelinePreviewLoader({
            width: TIMELINE_PREVIEW_WIDTH,
            height: TIMELINE_PREVIEW_HEIGHT,
            cacheLimit: TIMELINE_PREVIEW_CACHE_LIMIT,
            frameStepSec: TIMELINE_PREVIEW_FRAME_STEP_SEC,
            seekDelayMs: TIMELINE_PREVIEW_SEEK_DELAY_MS
        })
        unsubscribePreviewLoader = previewLoader.subscribe((snapshot) => {
            const nextUrl = String(snapshot?.url || '').trim()
            hoverThumbnailUrl.value = nextUrl
            hoverPreviewLoading.value = Boolean(
                snapshot?.status === 'loading' && !nextUrl && !hoverPreviewVideoSource.value
            )
            if (nextUrl) hoverPreviewVideoReady.value = false
            if (snapshot?.status !== 'error') return
            hoverPreviewLoading.value = false
            const fallbackSource = String(props.sourceUrl || '').trim()
            if (!fallbackSource || previewFallbackTried.value) return
            if (activePreviewSource.value === fallbackSource) return
            previewFallbackTried.value = true
            activePreviewSource.value = fallbackSource
            previewLoader?.setSource(fallbackSource)
            if (safeDurationSec.value > 0 && (hoverActive.value || hoverSec.value > 0)) {
                previewLoader?.requestFrame(clampNumber(hoverSec.value, 0, safeDurationSec.value), {
                    immediate: true
                })
            }
        })
    }
    return previewLoader
}

function resolvePreferredPreviewSource() {
    const preferred = String(props.previewSourceUrl || '').trim()
    if (preferred) return preferred
    return String(props.sourceUrl || '').trim()
}

const hoverPreviewVideoSource = computed(
    () => activePreviewSource.value || resolvePreferredPreviewSource()
)

function syncHoverPreviewVideo() {
    const node = hoverPreviewVideoRef.value
    if (!(node instanceof HTMLVideoElement)) return
    const source = hoverPreviewVideoSource.value
    if (!source || !hoverActive.value || safeDurationSec.value <= 0) return

    const nextSec = clampNumber(hoverSec.value, 0, safeDurationSec.value)
    const applySeek = () => {
        try {
            if (Math.abs(Number(node.currentTime || 0) - nextSec) > 0.08) {
                node.currentTime = nextSec
            }
        } catch {
            // Browser can delay seeking until metadata is ready.
        }
    }

    if (node.readyState >= 1) {
        applySeek()
        return
    }

    const onMetadata = () => {
        node.removeEventListener('loadedmetadata', onMetadata)
        applySeek()
    }
    node.addEventListener('loadedmetadata', onMetadata, { once: true })
}

function onHoverPreviewVideoReady() {
    hoverPreviewVideoReady.value = true
    hoverPreviewLoading.value = false
    syncHoverPreviewVideo()
}

function configurePreviewSource(loader) {
    if (!loader) return ''
    const source = resolvePreferredPreviewSource()
    if (!source) return ''
    if (activePreviewSource.value === source) return source
    activePreviewSource.value = source
    loader.setSource(source)
    lastQueuedPreviewSec = -1
    return source
}

function queuePreviewFrameAt(seconds, { immediate = false, force = false } = {}) {
    if (safeDurationSec.value <= 0) return
    const targetSeconds = clampNumber(seconds, 0, safeDurationSec.value)
    if (
        !force &&
        lastQueuedPreviewSec >= 0 &&
        Math.abs(lastQueuedPreviewSec - targetSeconds) < TIMELINE_PREVIEW_MIN_DELTA_SEC
    ) {
        return
    }
    const loader = ensurePreviewLoader()
    if (!loader) return
    const source = configurePreviewSource(loader)
    if (!source) return
    lastQueuedPreviewSec = targetSeconds
    loader.requestFrame(targetSeconds, { immediate })
}

// --- Waveform Decoding Logic ---
async function ensureDecodedPeaks() {
    if (normalizedPeaks.value.length || !isWaveformMode.value) {
        extractedPeaks.value = []
        return
    }
    const sourceUrl = String(props.sourceUrl || '').trim()
    if (!sourceUrl || !props.decodeAudioPeaks || IS_JSDOM) return

    const cacheKey = props.mediaKey || sourceUrl
    if (DECODED_PEAKS_CACHE.has(cacheKey)) {
        extractedPeaks.value = DECODED_PEAKS_CACHE.get(cacheKey)
        return
    }

    if (decodeAbortController) decodeAbortController.abort()
    const runId = ++decodeRunId
    const controller = new AbortController()
    decodeAbortController = controller

    try {
        const peaks = await decodePeaksFromSource(sourceUrl, controller.signal)
        if (runId !== decodeRunId) return
        extractedPeaks.value = peaks
        DECODED_PEAKS_CACHE.set(cacheKey, peaks)
        while (DECODED_PEAKS_CACHE.size > DECODED_PEAKS_CACHE_MAX_ITEMS) {
            const oldestKey = DECODED_PEAKS_CACHE.keys().next().value
            if (!oldestKey) break
            DECODED_PEAKS_CACHE.delete(oldestKey)
        }
    } catch {
        if (runId === decodeRunId) extractedPeaks.value = []
    } finally {
        if (runId === decodeRunId) decodeAbortController = null
    }
}

// --- Interaction Handlers ---
function onModelUpdate(value) {
    emit('update:modelValue', Number(value || 0))
}

function onHoverChange(payload) {
    if (!payload?.active || safeDurationSec.value <= 0) {
        hoverActive.value = false
        hoverRatio.value = 0
        hoverSec.value = 0
        hoverPreviewLoading.value = false
        lastQueuedPreviewSec = -1
        return
    }
    hoverActive.value = true
    hoverRatio.value = clampUnit(Number(payload.ratio || 0))
    hoverSec.value = clampNumber(payload.value, 0, safeDurationSec.value)
    if (!isWaveformMode.value) {
        const isDragging = Boolean(payload?.dragging)
        queuePreviewFrameAt(hoverSec.value, {
            immediate: isDragging,
            force: isDragging
        })
    }
}

watch(
    () => [hoverActive.value, hoverSec.value, hoverPreviewVideoSource.value],
    async () => {
        if (!hoverActive.value) return
        await nextTick()
        syncHoverPreviewVideo()
    },
    { flush: 'post' }
)

watch(
    () => hoverPreviewVideoSource.value,
    () => {
        hoverPreviewVideoReady.value = false
    }
)

// --- Watchers & Lifecycle ---
watch(
    () => [props.sourceUrl, props.previewSourceUrl, props.mediaKey, props.mode],
    () => {
        hoverThumbnailUrl.value = ''
        hoverPreviewLoading.value = false
        clearPreviewLoader()
        activePreviewSource.value = ''
        hoverPreviewVideoReady.value = false
        previewFallbackTried.value = false
        lastQueuedPreviewSec = -1
        if (!isWaveformMode.value && hoverActive.value && safeDurationSec.value > 0) {
            queuePreviewFrameAt(hoverSec.value, { immediate: true, force: true })
        }
        void ensureDecodedPeaks()
    },
    { immediate: true }
)

onBeforeUnmount(() => {
    clearPreviewLoader()
    if (decodeAbortController) decodeAbortController.abort()
})
</script>

<template>
    <CanvasRangeBase
        class="media-timeline-slider"
        :class="[
            isWaveformMode ? 'waveform-seekbar' : 'video-range-seekbar',
            !isWaveformMode && visibleTimelineLabels.length ? 'has-timeline-labels' : ''
        ]"
        :model-value="modelValueSec"
        :min="0"
        :max="inputMax"
        :step="step"
        :disabled="inputDisabled"
        :aria-label="ariaLabel"
        :aria-value-text="formatClock(modelValueSec)"
        :hover-enabled="true"
        :animate-when-playing="true"
        :is-playing="isPlaying"
        :playback-rate="playbackRate"
        :keyboard-interaction="true"
        :keyboard-step="keyboardSeekStep"
        :page-step="pageStepValue"
        :sync-drift-sec="0.08"
        :reset-value="resetValue"
        :hint-u="hint || undefined"
        :interaction-mode="'free'"
        :thumb-hit-radius="16"
        :canvas-width="isWaveformMode ? 1280 : 900"
        :canvas-height="isWaveformMode ? 72 : 28"
        :default-inset-x="12"
        :default-inset-y="2"
        :draw-fn="drawTimeline"
        :draw-deps="[
            resolvedPeaks,
            isWaveformMode,
            minVisualBars,
            maxVisualBars,
            playedValueSec,
            bufferedValueSec,
            visibleTimelineLabels
        ]"
        @update:model-value="onModelUpdate"
        @interaction-start="emit('interaction-start')"
        @interaction-end="emit('interaction-end')"
        @hover-change="onHoverChange"
    >
        <template
            #default="{
                visualValue,
                isDragging,
                trackRect,
                hoverActive: hActive,
                hoverRatio: hRatio,
                hoverValue: hValue
            }"
        >
            <AppSlider
                v-if="!isWaveformMode"
                :id="proxyInputId"
                :name="proxyInputName"
                class="video-range-seekbar-input video-range-seekbar-input--proxy"
                :min="0"
                :max="inputMax"
                :step="step"
                :model-value="visualValue"
                :disabled="inputDisabled"
                :aria-label="ariaLabel"
                @input="onModelUpdate($event.target.value)"
            />

            <div
                v-if="!isWaveformMode && (hoverActive || (isDragging && safeDurationSec > 0))"
                class="video-range-hover-hint"
                :style="{
                    left: `${trackRect.x}px`,
                    transform: `translateX(${(Number(hRatio) * trackRect.width).toFixed(4)}px) translateX(-50%)`
                }"
            >
                <img
                    v-if="hoverThumbnailUrl"
                    class="video-range-hover-preview"
                    :src="hoverThumbnailUrl"
                    loading="lazy"
                    decoding="async"
                    alt=""
                />
                <video
                    v-else-if="hoverPreviewVideoSource"
                    :key="hoverPreviewVideoSource"
                    ref="hoverPreviewVideoRef"
                    class="video-range-hover-preview"
                    :src="hoverPreviewVideoSource"
                    muted
                    playsinline
                    preload="auto"
                    @loadedmetadata="onHoverPreviewVideoReady"
                    @loadeddata="onHoverPreviewVideoReady"
                    @canplay="onHoverPreviewVideoReady"
                    @seeked="onHoverPreviewVideoReady"
                />
                <div v-else class="video-range-hover-preview-placeholder" aria-hidden="true">
                    <span class="video-range-hover-dot video-range-hover-dot--1" />
                    <span class="video-range-hover-dot video-range-hover-dot--2" />
                    <span class="video-range-hover-dot video-range-hover-dot--3" />
                </div>
                <div
                    v-if="hoverPreviewLoading && !hoverPreviewVideoSource"
                    class="video-range-hover-preview-loading"
                    aria-hidden="true"
                >
                    <span class="video-range-hover-dot video-range-hover-dot--1" />
                    <span class="video-range-hover-dot video-range-hover-dot--2" />
                    <span class="video-range-hover-dot video-range-hover-dot--3" />
                </div>
                <span class="video-range-hover-time">{{ formatClock(hoverSec) }}</span>
            </div>

            <div
                v-if="!isWaveformMode && visibleTimelineLabels.length"
                class="video-range-chapters"
                :style="{
                    left: `${trackRect.x}px`,
                    width: `${trackRect.width}px`
                }"
            >
                <span
                    v-for="chapter in visibleTimelineLabels"
                    :key="chapter.id"
                    class="video-range-chapter-label"
                    :style="{ left: `${(chapter.ratio * 100).toFixed(4)}%` }"
                    :title="`${chapter.timeLabel} - ${chapter.label}`"
                >
                    <span class="video-range-chapter-tick" aria-hidden="true" />
                    <span class="video-range-chapter-text">{{ chapter.label }}</span>
                </span>
            </div>

            <div
                v-if="isWaveformMode && hActive && hValue !== null"
                class="waveform-hover-hint"
                :style="{
                    left: `${trackRect.x}px`,
                    transform: `translateX(${(Number(hRatio) * trackRect.width).toFixed(4)}px) translateX(-50%)`
                }"
            >
                {{ formatClock(hValue) }}
            </div>
        </template>
    </CanvasRangeBase>
</template>
