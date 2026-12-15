<script setup>
import { computed } from 'vue'

import CanvasRangeBase from '@/shared/ui/controls/CanvasRangeBase.vue'
import { clampNumber, clampUnit } from '@/shared/lib/math/number.js'
import {
    parsePixelValue,
    peakSampleArray,
    readCssColor,
    readCssColorList,
    normalizeUnitArray
} from '@/shared/ui/controls/lib/canvasSlider.js'

const props = defineProps({
    modelValue: { type: Number, default: 0 },
    min: { type: Number, default: 0 },
    max: { type: Number, default: 1 },
    step: { type: Number, default: 0.01 },
    barCount: { type: Number, default: 72 },
    profile: {
        type: String,
        default: 'wave',
        validator: (value) => ['wave', 'ramp', 'flat', 'hill'].includes(String(value || ''))
    },
    bars: { type: Array, default: () => [] },
    ariaLabel: { type: String, default: '' },
    ariaValueText: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    showPlayhead: { type: Boolean, default: true },
    wheelStep: { type: Number, default: 0 },
    showValueHint: { type: Boolean, default: false },
    valueHintMode: {
        type: String,
        default: 'percent',
        validator: (value) => ['percent', 'value'].includes(String(value || '').toLowerCase())
    },
    orientation: {
        type: String,
        default: 'horizontal',
        validator: (value) =>
            ['horizontal', 'vertical'].includes(
                String(value || '')
                    .trim()
                    .toLowerCase()
            )
    },
    resetValue: { type: Number, default: null },
    valueScale: {
        type: String,
        default: 'linear',
        validator: (value) => ['linear', 'log'].includes(String(value || '').toLowerCase())
    },
    valueScalePower: { type: Number, default: 2.2 }
})

const emit = defineEmits(['update:modelValue', 'interaction-start', 'interaction-end'])

const minValue = computed(() => {
    const value = Number(props.min)
    return Number.isFinite(value) ? value : 0
})

const maxValue = computed(() => {
    const raw = Number(props.max)
    if (!Number.isFinite(raw)) return minValue.value + 1
    if (raw <= minValue.value) return minValue.value + 1
    return raw
})

const rangeValue = computed(() => maxValue.value - minValue.value)

const numericValue = computed(() =>
    clampNumber(Number(props.modelValue), minValue.value, maxValue.value)
)

const scaleMode = computed(() =>
    String(props.valueScale || 'linear')
        .trim()
        .toLowerCase()
)

const safeScalePower = computed(() => {
    const numeric = Number(props.valueScalePower || 2.2)
    if (!Number.isFinite(numeric)) return 2.2
    return Math.max(1.1, Math.min(5, numeric))
})

function normalizeToUnit(value) {
    if (rangeValue.value <= 0) return 0
    return clampUnit((Number(value || 0) - minValue.value) / rangeValue.value)
}

function denormalizeFromUnit(unit) {
    return minValue.value + clampUnit(unit) * rangeValue.value
}

function actualUnitToVisualUnit(unit) {
    const normalized = clampUnit(unit)
    if (scaleMode.value !== 'log') return normalized
    return Math.pow(normalized, 1 / safeScalePower.value)
}

function visualUnitToActualUnit(unit) {
    const normalized = clampUnit(unit)
    if (scaleMode.value !== 'log') return normalized
    return Math.pow(normalized, safeScalePower.value)
}

const visualModelValue = computed(() =>
    denormalizeFromUnit(actualUnitToVisualUnit(normalizeToUnit(numericValue.value)))
)

const progressRatio = computed(() => {
    return actualUnitToVisualUnit(normalizeToUnit(numericValue.value))
})

const progressPercent = computed(() => progressRatio.value * 100)

const isVertical = computed(
    () =>
        String(props.orientation || 'horizontal')
            .trim()
            .toLowerCase() === 'vertical'
)

const barsStyle = computed(() => ({
    '--tone-bars': String(Math.max(1, Math.floor(Number(props.barCount || 1)))),
    '--tone-progress': `${progressPercent.value}%`
}))

function getPrecision(step) {
    const text = String(step || '')
    const index = text.indexOf('.')
    if (index < 0) return 0
    return text.length - index - 1
}

function sampleBars(list, targetCount) {
    const source = normalizeUnitArray(list)
    if (!source.length) return buildProfileBars(targetCount, props.profile)
    if (source.length <= targetCount) {
        return source.length === targetCount
            ? source
            : buildProfileBars(targetCount, props.profile).map(
                  (fallback, index) => source[index] ?? fallback
              )
    }
    return peakSampleArray(source, targetCount, { clampToUnit: true })
}

function buildProfileBars(count, profile) {
    const bars = []
    for (let i = 0; i < count; i += 1) {
        const ratio = count <= 1 ? 0 : i / (count - 1)
        let value
        if (profile === 'ramp') {
            value = 0.12 + Math.pow(ratio, 0.85) * 0.88
        } else if (profile === 'hill') {
            const distanceFromCenter = count <= 1 ? 0 : Math.abs(ratio * 2 - 1)
            const dome = 1 - Math.pow(distanceFromCenter, 1.65)
            const harmonicA = Math.sin((i + 1.7) * 0.61) * 0.075
            const harmonicB = Math.sin((i + 3.3) * 0.17) * 0.045
            const texture = (harmonicA + harmonicB) * (0.35 + dome * 0.65)
            value = 0.16 + dome * 0.78 + texture
        } else if (profile === 'flat') {
            value = 0.66
        } else {
            const harmonicA = Math.sin(i * 0.38) * 0.55
            const harmonicB = Math.sin(i * 0.12) * 0.3
            const harmonicC = Math.sin(i * 0.05) * 0.15
            value = clampUnit((harmonicA + harmonicB + harmonicC + 1) / 2)
        }
        bars.push(clampUnit(value))
    }
    return bars
}

function resolveCanvasBars(count) {
    const safeCount = Math.max(1, Math.floor(Number(count || 1)))
    const sourceBars = Array.isArray(props.bars) ? props.bars : []
    if (sourceBars.length) return sampleBars(sourceBars, safeCount)
    return buildProfileBars(safeCount, props.profile)
}

function resolveHintText(visualValue, visualRatio) {
    const mode = String(props.valueHintMode || 'percent')
        .trim()
        .toLowerCase()
    if (mode === 'value') {
        const precision = props.step
            ? Math.min(4, Math.max(0, getPrecision(Number(props.step || 0))))
            : 2
        const value = Number(visualValue || 0)
        return Number.isFinite(value) ? String(value.toFixed(precision)) : '0'
    }
    return `${Math.round(clampUnit(visualRatio) * 100)}%`
}

function resolvePlayheadStyle(trackRect, ratio, vertical) {
    if (vertical) {
        const y =
            Number(trackRect?.y || 0) + Number(trackRect?.height || 0) * (1 - clampUnit(ratio))
        return { top: `${Math.round(y * 100) / 100}px` }
    }
    const x = Number(trackRect?.x || 0) + Number(trackRect?.width || 0) * clampUnit(ratio)
    return { left: `${Math.round(x * 100) / 100}px` }
}

function drawToneBars(payload) {
    const { ctx, trackRect, visualRatio: ratio, isVertical: vertical, rootElement } = payload || {}
    if (!ctx || !trackRect) return

    const style = rootElement instanceof HTMLElement ? getComputedStyle(rootElement) : null
    const gap = Math.max(0, parsePixelValue(style?.getPropertyValue?.('--tone-canvas-bar-gap'), 1))
    const preferredBarWidth = Math.max(
        0.8,
        parsePixelValue(style?.getPropertyValue?.('--tone-canvas-bar-width'), 1.2)
    )
    const barUnplayed = readCssColor(
        style,
        '--slider-bar-unplayed',
        readCssColor(style, '--tone-canvas-bar-unplayed', 'currentColor')
    )
    const barPlayed = readCssColorList(
        style,
        ['--slider-bar-played', '--tone-canvas-bar-played'],
        'currentColor'
    )
    const barGlow = readCssColorList(
        style,
        ['--slider-bar-glow', '--tone-canvas-bar-glow'],
        barPlayed
    )

    const barsCount = vertical
        ? Math.max(1, Math.floor((trackRect.height + gap) / (preferredBarWidth + gap)))
        : Math.max(1, Math.floor((trackRect.width + gap) / (preferredBarWidth + gap)))
    const bars = resolveCanvasBars(barsCount)
    if (!bars.length) return

    let barWidth = preferredBarWidth
    const maxSpan = vertical ? trackRect.height : trackRect.width
    const requiredWidth = bars.length * barWidth + (bars.length - 1) * gap
    if (requiredWidth > maxSpan) {
        barWidth = Math.max(0.8, (maxSpan - (bars.length - 1) * gap) / bars.length)
    }

    const minimumHeightRatio = 0.15
    const playheadX = trackRect.x + trackRect.width * clampUnit(ratio)
    const playheadY = trackRect.y + trackRect.height * (1 - clampUnit(ratio))

    for (let index = 0; index < bars.length; index += 1) {
        const normalized = clampUnit(Number(bars[index] || 0))
        if (vertical) {
            const y = trackRect.y + trackRect.height - barWidth - index * (barWidth + gap)
            if (y < trackRect.y - 0.5) break
            const barSpan = Math.max(
                1,
                trackRect.width * (minimumHeightRatio + normalized * (1 - minimumHeightRatio))
            )
            const x = trackRect.x + (trackRect.width - barSpan) / 2
            const centerY = y + barWidth / 2
            const isPlayed = centerY >= playheadY
            const glowZone = Math.abs(centerY - playheadY) <= Math.max(1, barWidth + 0.5)

            if (glowZone) ctx.fillStyle = barGlow
            else ctx.fillStyle = isPlayed ? barPlayed : barUnplayed

            ctx.fillRect(x, y, barSpan, Math.max(0.8, barWidth))
            continue
        }

        const x = trackRect.x + index * (barWidth + gap)
        if (x > trackRect.x + trackRect.width + 0.5) break
        const barHeight = Math.max(
            1,
            trackRect.height * (minimumHeightRatio + normalized * (1 - minimumHeightRatio))
        )
        const y = trackRect.y + trackRect.height - barHeight
        const centerX = x + barWidth / 2
        const isPlayed = centerX <= playheadX
        const glowZone = Math.abs(centerX - playheadX) <= Math.max(1, barWidth + 0.5)

        if (glowZone) ctx.fillStyle = barGlow
        else ctx.fillStyle = isPlayed ? barPlayed : barUnplayed

        ctx.fillRect(x, y, Math.max(0.8, barWidth), barHeight)
    }
}

function onInteractionStart() {
    emit('interaction-start')
}

function onInteractionEnd() {
    emit('interaction-end')
}

function onModelUpdate(value) {
    const visualUnit = normalizeToUnit(Number(value || 0))
    const actualValue = denormalizeFromUnit(visualUnitToActualUnit(visualUnit))
    emit('update:modelValue', Number(actualValue || 0))
}
</script>

<template>
    <CanvasRangeBase
        class="tone-slider"
        :class="[
            `tone-slider--${profile}`,
            {
                'tone-slider--hint-enabled': showValueHint,
                'tone-slider--vertical': isVertical
            }
        ]"
        :style="barsStyle"
        :model-value="visualModelValue"
        :min="min"
        :max="max"
        :step="step"
        :disabled="disabled"
        :orientation="orientation"
        :aria-label="ariaLabel || undefined"
        :aria-value-text="ariaValueText || undefined"
        :wheel-step="wheelStep"
        :reset-value="resetValue"
        :inset-x-var="'--tone-rail-inset-x'"
        :inset-y-var="'--tone-rail-inset-y'"
        :default-inset-x="8"
        :default-inset-y="4"
        canvas-class="tone-slider-canvas"
        :draw-fn="drawToneBars"
        :draw-deps="[profile, barCount, bars]"
        @update:model-value="onModelUpdate"
        @interaction-start="onInteractionStart"
        @interaction-end="onInteractionEnd"
    >
        <template #default="{ trackRect, visualRatio }">
            <span
                v-if="showPlayhead"
                class="tone-slider-playhead"
                :style="resolvePlayheadStyle(trackRect, visualRatio, isVertical)"
                aria-hidden="true"
            />
            <span
                v-if="showValueHint"
                class="tone-slider-value-hint"
                :style="resolvePlayheadStyle(trackRect, visualRatio, isVertical)"
                aria-hidden="true"
            >
                {{ resolveHintText(numericValue, visualUnitToActualUnit(visualRatio)) }}
            </span>
        </template>
    </CanvasRangeBase>
</template>
