<script setup>
import { computed } from 'vue'

import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import ToneSlider from '@/shared/ui/controls/ToneSlider.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import { clampNumber } from '@/shared/lib/math/number.js'
import {
    DEFAULT_SPEED_OPTIONS,
    DEFAULT_QUALITY_OPTIONS,
    sharedVideoTransportProps
} from './videoControlsProps'

const props = defineProps(sharedVideoTransportProps)

const volumeSliderValue = computed(() => {
    if (props.muted) return 0
    return clampNumber(Number(props.volume || 0), 0, 1)
})

const volumeIconName = computed(() => {
    const muted = Boolean(props.muted)
    const volume = clampNumber(Number(props.volume || 0), 0, 1)
    if (muted || volume <= 0.001) return 'volume-mute'
    if (volume <= 0.5) return 'volume-low'
    return 'volume-high'
})

const resolvedPlayLabel = computed(() => {
    if (props.playLabel) return props.playLabel
    return props.isPlaying ? '' : ''
})

const resolvedMuteLabel = computed(() => {
    if (props.muteLabel) return props.muteLabel
    return props.muted ? ' ' : ' '
})

const resolvedVolumeLabel = computed(() => props.volumeLabel || '')
const resolvedSpeedLabel = computed(() => props.speedLabel || ' ')
const resolvedQualityLabel = computed(() => props.qualityLabel || ' ')
const resolvedSpeedOptions = computed(() => {
    const options = Array.isArray(props.speedOptions) ? props.speedOptions : []
    return options.length ? options : DEFAULT_SPEED_OPTIONS
})
const resolvedQualityOptions = computed(() => {
    const options = Array.isArray(props.qualityOptions) ? props.qualityOptions : []
    return options.length ? options : DEFAULT_QUALITY_OPTIONS
})

function resolveTestId(suffix) {
    const prefix = String(props.testIdPrefix || '').trim()
    if (!prefix) return undefined
    return `${prefix}-${suffix}`
}

function callHandler(handler, ...args) {
    if (typeof handler !== 'function') return
    handler(...args)
}
</script>

<template>
    <AppButton
        variant="secondary"
        size="sm"
        icon-only
        :icon="isPlaying ? 'pause' : 'play'"
        icon-size="20"
        :data-testid="resolveTestId('play-toggle')"
        :title="resolvedPlayLabel"
        :hint-u="resolvedPlayLabel"
        @click="callHandler(onTogglePlayback)"
    />

    <AppButton
        variant="secondary"
        size="sm"
        icon-only
        :icon="volumeIconName"
        icon-size="20"
        :data-testid="resolveTestId('mute')"
        :title="resolvedMuteLabel"
        :hint-u="resolvedMuteLabel"
        @click="callHandler(onToggleMute)"
    />

    <ToneSlider
        :data-testid="resolveTestId('volume')"
        :class="volumeSliderClass"
        :name="volumeSliderName"
        :model-value="volumeSliderValue"
        :min="0"
        :max="1"
        :step="0.05"
        profile="ramp"
        value-scale="log"
        :value-scale-power="2.2"
        :bar-count="Math.max(12, Number(volumeBarCount || 44))"
        :show-playhead="true"
        :show-value-hint="true"
        value-hint-mode="percent"
        :wheel-step="0.02"
        :reset-value="1"
        :aria-label="resolvedVolumeLabel"
        :aria-value-text="`${Math.round(volumeSliderValue * 100)}%`"
        @update:model-value="callHandler(onSetVolume, $event)"
    />

    <AppSelect
        v-if="showSpeed"
        class="viewer-video-speed-select"
        :data-testid="resolveTestId('speed')"
        :name="`${volumeSliderName}-speed`"
        :model-value="speed"
        :options="resolvedSpeedOptions"
        :min-width="100"
        placeholder="Скорость"
        :searchable="false"
        :close-on-hover-leave="true"
        :aria-label="resolvedSpeedLabel"
        :hint-u="speedHint"
        @update:model-value="callHandler(onSetSpeed, $event)"
        @open="callHandler(onSpeedOpen)"
        @close="callHandler(onSpeedClose)"
        @focusin="callHandler(onSpeedFocusIn)"
        @focusout="callHandler(onSpeedFocusOut, $event)"
    />

    <AppSelect
        v-if="showQuality"
        class="viewer-video-speed-select"
        :data-testid="resolveTestId('quality')"
        :name="`${volumeSliderName}-quality`"
        :model-value="quality"
        :options="resolvedQualityOptions"
        :min-width="110"
        placeholder="Качество"
        :searchable="false"
        :close-on-hover-leave="true"
        :aria-label="resolvedQualityLabel"
        :hint-u="qualityHint"
        @update:model-value="callHandler(onSetQuality, $event)"
        @open="callHandler(onQualityOpen)"
        @close="callHandler(onQualityClose)"
        @focusin="callHandler(onQualityFocusIn)"
        @focusout="callHandler(onQualityFocusOut, $event)"
    />
</template>
