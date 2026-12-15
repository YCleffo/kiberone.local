<script setup>
import { computed, ref, watch } from 'vue'

import MediaTimelineSlider from '@/features/media/components/video/MediaTimelineSlider.vue'
import VideoTransportControls from '@/features/media/components/video/VideoTransportControls.vue'
import VideoControlsLayout from '@/features/media/components/video/VideoControlsLayout.vue'
import { clampNumber } from '@/shared/lib/math/number.js'
import { formatClock } from '@/shared/ui/controls/lib/canvasSlider.js'
import { sharedVideoViewerProps } from './videoControlsProps'

const props = defineProps(sharedVideoViewerProps)

const safeDurationSec = computed(() => Math.max(0, Number(props.durationSec || 0)))
const safeCurrentSec = computed(() =>
    clampNumber(Number(props.currentSec || 0), 0, safeDurationSec.value)
)
const safeBufferedSec = computed(() =>
    clampNumber(Number(props.bufferedSec || 0), 0, safeDurationSec.value)
)
const safeTimelineModelSec = computed(() =>
    clampNumber(Number(props.timelineModelValue || 0), 0, safeDurationSec.value)
)
const timelineInteracting = ref(false)
const timelineDisplaySec = ref(0)
const timelinePendingSeekSec = ref(null)

const resolvedPlaybackRate = computed(() => {
    const explicitRate = Number(props.timelinePlaybackRate || 0)
    if (Number.isFinite(explicitRate) && explicitRate > 0) return explicitRate
    const speed = Number(props.speed || 1)
    if (Number.isFinite(speed) && speed > 0) return speed
    return 1
})

const timelineVisualSec = computed(() =>
    timelineInteracting.value
        ? clampNumber(Number(timelineDisplaySec.value || 0), 0, safeDurationSec.value)
        : safeTimelineModelSec.value
)

function callHandler(handler, ...args) {
    if (typeof handler !== 'function') return
    handler(...args)
}

function resolveTestId(suffix) {
    const prefix = String(props.testIdPrefix || '').trim()
    if (!prefix) return undefined
    return `${prefix}-${suffix}`
}

function setControlsRowNode(node) {
    if (typeof props.controlsRowRefFn === 'function') {
        props.controlsRowRefFn(node || null)
    }
}

function formatTime(value) {
    if (typeof props.formatDuration === 'function') {
        return props.formatDuration(value)
    }
    return formatClock(value)
}

function emitSeek(nextSec, { force = false } = {}) {
    const normalized = clampNumber(Number(nextSec || 0), 0, safeDurationSec.value)
    if (!force && Math.abs(normalized - safeTimelineModelSec.value) <= 0.0005) return
    callHandler(props.onSeek, normalized)
}

function onTimelineModelUpdate(value) {
    const next = clampNumber(Number(value || 0), 0, safeDurationSec.value)
    timelineDisplaySec.value = next
    if (timelineInteracting.value) {
        timelinePendingSeekSec.value = next
        emitSeek(next, { force: true })
        return
    }
    emitSeek(next)
}

function onTimelineInteractionStart() {
    timelineInteracting.value = true
    timelineDisplaySec.value = safeTimelineModelSec.value
    timelinePendingSeekSec.value = safeTimelineModelSec.value
    callHandler(props.onInteractionStart)
}

function onTimelineInteractionEnd() {
    const pending = timelinePendingSeekSec.value
    timelineInteracting.value = false
    timelinePendingSeekSec.value = null
    if (pending !== null) {
        emitSeek(pending)
    }
    callHandler(props.onInteractionEnd)
}

watch(
    () => safeTimelineModelSec.value,
    (next) => {
        if (timelineInteracting.value) return
        timelineDisplaySec.value = next
    },
    { immediate: true }
)

watch(
    () => safeDurationSec.value,
    (duration) => {
        timelineDisplaySec.value = clampNumber(Number(timelineDisplaySec.value || 0), 0, duration)
        if (timelinePendingSeekSec.value === null) return
        timelinePendingSeekSec.value = clampNumber(
            Number(timelinePendingSeekSec.value || 0),
            0,
            duration
        )
    }
)
</script>

<template>
    <VideoControlsLayout
        :timeline-first="timelineFirst"
        :controls-class="controlsRowClass"
        :timeline-class="timelineClass"
        :controls-ref="setControlsRowNode"
    >
        <template #timeline>
            <MediaTimelineSlider
                :class="timelineSeekbarClass"
                :data-testid="resolveTestId('progress')"
                :model-value="timelineVisualSec"
                :played-value="safeCurrentSec"
                :buffered-value="safeBufferedSec"
                :duration="safeDurationSec"
                :source-url="sourceUrl"
                :preview-source-url="previewSourceUrl"
                :media-key="mediaKey"
                :timeline-labels="timelineLabels"
                :is-playing="isPlaying"
                :playback-rate="resolvedPlaybackRate"
                :step="timelineStep"
                :aria-label="timelineAriaLabel"
                @interaction-start="onTimelineInteractionStart"
                @interaction-end="onTimelineInteractionEnd"
                @update:model-value="onTimelineModelUpdate"
            />
            <div :class="timeClass">
                <span :data-testid="resolveTestId('current-time')">{{
                    formatTime(safeCurrentSec)
                }}</span>
                <span :data-testid="resolveTestId('duration')">{{
                    formatTime(safeDurationSec)
                }}</span>
            </div>
        </template>

        <template #controls>
            <slot name="before" />
            <VideoTransportControls
                :is-playing="isPlaying"
                :muted="muted"
                :volume="volume"
                :speed="speed"
                :on-toggle-playback="onTogglePlayback"
                :on-toggle-mute="onToggleMute"
                :on-set-volume="onSetVolume"
                :on-set-speed="onSetSpeed"
                :show-speed="showSpeed"
                :speed-options="speedOptions"
                :speed-hint="speedHint"
                :show-quality="showQuality"
                :quality="quality"
                :quality-options="qualityOptions"
                :quality-hint="qualityHint"
                :play-label="playLabel"
                :mute-label="muteLabel"
                :volume-label="volumeLabel"
                :speed-label="speedLabel"
                :quality-label="qualityLabel"
                :volume-slider-class="volumeSliderClass"
                :volume-slider-name="volumeSliderName"
                :volume-bar-count="volumeBarCount"
                :test-id-prefix="testIdPrefix"
                :on-speed-open="onSpeedOpen"
                :on-speed-close="onSpeedClose"
                :on-speed-focus-in="onSpeedFocusIn"
                :on-speed-focus-out="onSpeedFocusOut"
                :on-set-quality="onSetQuality"
                :on-quality-open="onQualityOpen"
                :on-quality-close="onQualityClose"
                :on-quality-focus-in="onQualityFocusIn"
                :on-quality-focus-out="onQualityFocusOut"
            />
            <slot name="after" />
        </template>
    </VideoControlsLayout>
</template>
