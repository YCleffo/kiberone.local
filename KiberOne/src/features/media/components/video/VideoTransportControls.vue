<script setup>
import { computed, ref, watch } from 'vue'

import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { clampNumber } from '@/shared/lib/math/number.js'
import {
    DEFAULT_SPEED_OPTIONS,
    DEFAULT_QUALITY_OPTIONS,
    sharedVideoTransportProps
} from './videoControlsProps'

const props = defineProps(sharedVideoTransportProps)
const settingsOpen = ref(false)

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

const resolvedPlayLabel = computed(() => props.playLabel || '')
const resolvedMuteLabel = computed(() => props.muteLabel || '')
const resolvedVolumeLabel = computed(() => props.volumeLabel || '')
const resolvedSpeedLabel = computed(() => props.speedLabel || 'Скорость')
const resolvedQualityLabel = computed(() => props.qualityLabel || 'Качество')
const resolvedSpeedOptions = computed(() => {
    const options = Array.isArray(props.speedOptions) ? props.speedOptions : []
    return options.length ? options : DEFAULT_SPEED_OPTIONS
})
const resolvedQualityOptions = computed(() => {
    const options = Array.isArray(props.qualityOptions) ? props.qualityOptions : []
    return options.length ? options : DEFAULT_QUALITY_OPTIONS
})
const showSettings = computed(
    () => Boolean(props.showSpeed || props.showQuality) && typeof props.onSetSpeed === 'function'
)

function resolveTestId(suffix) {
    const prefix = String(props.testIdPrefix || '').trim()
    if (!prefix) return undefined
    return `${prefix}-${suffix}`
}

function callHandler(handler, ...args) {
    if (typeof handler !== 'function') return
    handler(...args)
}

const handleSettingsOpenChange = (open) => {
    settingsOpen.value = open
    if (open) {
        callHandler(props.onSpeedOpen)
        callHandler(props.onQualityOpen)
    } else {
        callHandler(props.onSpeedClose)
        callHandler(props.onQualityClose)
    }
}

const chooseSpeed = (value) => {
    callHandler(props.onSetSpeed, value)
    handleSettingsOpenChange(false)
}

const chooseQuality = (value) => {
    callHandler(props.onSetQuality, value)
    handleSettingsOpenChange(false)
}

watch(
    () => props.showSpeed || props.showQuality,
    (visible) => {
        if (!visible) settingsOpen.value = false
    }
)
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

    <input
        :id="volumeSliderName"
        :data-testid="resolveTestId('volume')"
        type="range"
        class="video-volume-range"
        :name="volumeSliderName"
        :value="volumeSliderValue"
        min="0"
        max="1"
        step="0.05"
        :aria-label="resolvedVolumeLabel"
        :aria-valuetext="`${Math.round(volumeSliderValue * 100)}%`"
        @input="callHandler(onSetVolume, Number($event.target.value))"
    />

    <AppDropdown
        v-if="showSettings"
        :model-value="settingsOpen"
        class="video-settings-dropdown"
        menu-class="video-settings-menu"
        :menu-style="{ top: 'auto', bottom: 'calc(100% + var(--gap-6))', left: '0', right: 'auto', width: '246px' }"
        @update:model-value="handleSettingsOpenChange"
    >
        <template #header>
            <AppButton
                variant="secondary"
                size="sm"
                icon-only
                title="Настройки видео"
                aria-label="Настройки видео"
            >
                <AppIcon name="settings" :size="18" />
            </AppButton>
        </template>

        <div v-if="showQuality" class="video-settings-section f fdc g6">
            <span class="video-settings-label">{{ resolvedQualityLabel }}</span>
            <div class="video-settings-grid video-settings-grid--quality">
                <AppButton
                    v-for="option in resolvedQualityOptions"
                    :key="`quality-${option.value}`"
                    type="button"
                    variant="unstyled"
                    class="video-settings-chip f faic fjcc g4"
                    :class="{ 'is-active': quality === option.value }"
                    @click="chooseQuality(option.value)"
                >
                    <span>{{ option.label }}</span>
                    <AppIcon v-if="quality === option.value" name="check" :size="12" />
                </AppButton>
            </div>
        </div>

        <div v-if="showSpeed" class="video-settings-section f fdc g6">
            <span class="video-settings-label">{{ resolvedSpeedLabel }}</span>
            <div class="video-settings-grid video-settings-grid--speed">
                <AppButton
                    v-for="option in resolvedSpeedOptions"
                    :key="`speed-${option.value}`"
                    type="button"
                    variant="unstyled"
                    class="video-settings-chip f faic fjcc g4"
                    :class="{ 'is-active': Number(speed) === Number(option.value) }"
                    @click="chooseSpeed(option.value)"
                >
                    <span>{{ option.label }}</span>
                    <AppIcon v-if="Number(speed) === Number(option.value)" name="check" :size="12" />
                </AppButton>
            </div>
        </div>
    </AppDropdown>
</template>

<style scoped>
.video-volume-range {
    width: 86px;
    height: var(--padding-4);
    margin: 0;
    appearance: none;
    -webkit-appearance: none;
    border: none;
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    cursor: pointer;
}

.video-volume-range::-webkit-slider-thumb {
    width: 12px;
    height: 12px;
    appearance: none;
    -webkit-appearance: none;
    border: none;
    border-radius: 100%;
    background: var(--main-color);
    cursor: pointer;
}

.video-volume-range::-moz-range-thumb {
    width: 12px;
    height: 12px;
    border: none;
    border-radius: 100%;
    background: var(--main-color);
    cursor: pointer;
}

.video-settings-dropdown {
    width: auto;
    flex: 0 0 auto;
}

.video-settings-menu {
    left: 0;
    right: auto;
    width: 246px;
    padding: var(--padding-12);
    gap: var(--gap-12);
    background: var(--surface-raised);
    border-radius: var(--ui-radius);
    box-shadow:
        var(--shadow-elevation-medium),
        inset 0 0 0 1px var(--border-color-card);
    overflow: visible;
}

.video-settings-section {
    width: 100%;
}

.video-settings-label {
    color: var(--text-secondary);
    font-size: var(--font-size-11);
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.video-settings-grid {
    display: grid;
    gap: var(--gap-6);
    width: 100%;
}

.video-settings-grid--quality {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.video-settings-grid--speed {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.video-settings-chip {
    min-height: 32px;
    padding: var(--padding-6) var(--padding-8);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--border-control);
    font-size: var(--font-size-12);
    font-weight: 500;
    cursor: pointer;
    white-space: nowrap;
}

.video-settings-chip.is-active {
    background: var(--main-color);
    color: var(--text-on-accent);
    box-shadow: none;
    font-weight: 600;
}
</style>
