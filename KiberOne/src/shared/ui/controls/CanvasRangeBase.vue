<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { clampNumber, clampUnit } from '@/shared/lib/math/number.js'
import { getAppTransitionDuration } from '@/shared/lib/motion.js'
import { parsePixelValue } from '@/shared/ui/controls/lib/canvasSlider.js'

const props = defineProps({
    modelValue: { type: Number, default: 0 },
    min: { type: Number, default: 0 },
    max: { type: Number, default: 1 },
    step: { type: Number, default: 0.01 },
    disabled: { type: Boolean, default: false },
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
    ariaLabel: { type: String, default: '' },
    ariaValueText: { type: String, default: '' },
    wheelStep: { type: Number, default: 0 },
    keyboardStep: { type: Number, default: null },
    pageStep: { type: Number, default: null },
    keyboardInteraction: { type: Boolean, default: false },
    pointerCapture: { type: Boolean, default: true },
    interactionMode: {
        type: String,
        default: 'free',
        validator: (value) => ['free', 'thumb-only'].includes(String(value || '').trim())
    },
    thumbHitRadius: { type: Number, default: 14 },
    hoverEnabled: { type: Boolean, default: false },
    animateWhenPlaying: { type: Boolean, default: false },
    isPlaying: { type: Boolean, default: false },
    playbackRate: { type: Number, default: 1 },
    syncDriftSec: { type: Number, default: 0.35 },
    showCanvas: { type: Boolean, default: true },
    canvasClass: { type: String, default: '' },
    canvasWidth: { type: Number, default: 140 },
    canvasHeight: { type: Number, default: 36 },
    drawFn: { type: Function, default: null },
    drawDeps: { type: Array, default: () => [] },
    insetXVar: { type: String, default: '' },
    insetYVar: { type: String, default: '' },
    defaultInsetX: { type: Number, default: 0 },
    defaultInsetY: { type: Number, default: 0 },
    tabIndex: { type: Number, default: 0 }
})

const emit = defineEmits([
    'update:modelValue',
    'interaction-start',
    'interaction-end',
    'hover-change'
])

const rootRef = ref(null)
const canvasRef = ref(null)
const dragging = ref(false)
const keyboardSeeking = ref(false)
const rootWidth = ref(1)
const rootHeight = ref(1)
const insetX = ref(Math.max(0, Number(props.defaultInsetX || 0)))
const insetY = ref(Math.max(0, Number(props.defaultInsetY || 0)))
const hoverActive = ref(false)
const hoverRatio = ref(0)
const hoverValue = ref(null)
const thumbHot = ref(false)
const animatedValue = ref(0)
const interactionScale = ref(1)

let resizeObserver = null
let drawFrameId = 0
let dragFrameId = 0
let pendingDragRatio = null
let playheadFrameId = 0
let playheadLastTs = 0
let interactionFrameId = 0
let interactionTarget = 1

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

const stepValue = computed(() => {
    const raw = Number(props.step)
    if (!Number.isFinite(raw) || raw <= 0) return null
    return raw
})

const rangeValue = computed(() => maxValue.value - minValue.value)

const isVertical = computed(
    () =>
        String(props.orientation || 'horizontal')
            .trim()
            .toLowerCase() === 'vertical'
)

const currentValue = computed(() =>
    clampNumber(Number(props.modelValue), minValue.value, maxValue.value)
)

const currentRatio = computed(() => {
    if (rangeValue.value <= 0) return 0
    return clampUnit((currentValue.value - minValue.value) / rangeValue.value)
})
const isThumbOnlyInteraction = computed(
    () =>
        String(props.interactionMode || '')
            .trim()
            .toLowerCase() === 'thumb-only'
)

const visualValue = computed(() => {
    if (!props.animateWhenPlaying) return currentValue.value
    return clampNumber(Number(animatedValue.value || 0), minValue.value, maxValue.value)
})

const visualRatio = computed(() => {
    if (rangeValue.value <= 0) return 0
    return clampUnit((visualValue.value - minValue.value) / rangeValue.value)
})

const trackRect = computed(() => {
    const width = Math.max(1, Number(rootWidth.value || 1))
    const height = Math.max(1, Number(rootHeight.value || 1))
    const safeInsetX = Math.min(
        Math.max(0, Number(insetX.value || 0)),
        Math.max(0, width / 2 - 0.5)
    )
    const safeInsetY = Math.min(
        Math.max(0, Number(insetY.value || 0)),
        Math.max(0, height / 2 - 0.5)
    )
    return {
        x: safeInsetX,
        y: safeInsetY,
        width: Math.max(1, width - safeInsetX * 2),
        height: Math.max(1, height - safeInsetY * 2)
    }
})

function getPrecision(step) {
    const text = String(step || '')
    const index = text.indexOf('.')
    if (index < 0) return 0
    return Math.max(0, Math.min(8, text.length - index - 1))
}

function normalizeToStep(value) {
    const bounded = clampNumber(value, minValue.value, maxValue.value)
    if (!stepValue.value) return bounded
    const step = stepValue.value
    const precision = getPrecision(step)
    const units = Math.round((bounded - minValue.value) / step)
    const rounded = minValue.value + units * step
    return clampNumber(Number(rounded.toFixed(precision)), minValue.value, maxValue.value)
}

function valueFromRatio(ratio) {
    const raw = minValue.value + clampUnit(ratio) * rangeValue.value
    return normalizeToStep(raw)
}

function getPlaybackRate() {
    const raw = Number(props.playbackRate || 1)
    if (!Number.isFinite(raw) || raw <= 0) return 1
    return Math.max(0.25, Math.min(4, raw))
}

function getKeyboardStep() {
    const configured = Number(props.keyboardStep)
    if (Number.isFinite(configured) && configured > 0) return configured
    return stepValue.value || rangeValue.value / 100 || 0.01
}

function getPageStep() {
    const configured = Number(props.pageStep)
    if (Number.isFinite(configured) && configured > 0) return configured
    return getKeyboardStep() * 10
}

function emitHoverState(active, ratio = null) {
    if (!props.hoverEnabled) return
    if (!active) {
        hoverActive.value = false
        hoverRatio.value = 0
        hoverValue.value = null
        emit('hover-change', {
            active: false,
            ratio: null,
            value: null,
            dragging: dragging.value
        })
        return
    }
    const normalizedRatio = clampUnit(ratio)
    const value = minValue.value + normalizedRatio * rangeValue.value
    hoverActive.value = true
    hoverRatio.value = normalizedRatio
    hoverValue.value = clampNumber(value, minValue.value, maxValue.value)
    emit('hover-change', {
        active: true,
        ratio: hoverRatio.value,
        value: hoverValue.value,
        dragging: dragging.value
    })
}

function clearHoverState() {
    emitHoverState(false)
    thumbHot.value = false
}

function refreshMetrics() {
    const node = rootRef.value
    if (!(node instanceof HTMLElement)) return
    const rect = node.getBoundingClientRect()
    rootWidth.value = Math.max(1, Number(rect.width || node.clientWidth || 1))
    rootHeight.value = Math.max(1, Number(rect.height || node.clientHeight || 1))

    if (typeof getComputedStyle !== 'function') return
    const style = getComputedStyle(node)
    if (props.insetXVar) {
        insetX.value = Math.max(
            0,
            parsePixelValue(
                style.getPropertyValue(props.insetXVar),
                Number(props.defaultInsetX || 0)
            )
        )
    }
    if (props.insetYVar) {
        insetY.value = Math.max(
            0,
            parsePixelValue(
                style.getPropertyValue(props.insetYVar),
                Number(props.defaultInsetY || 0)
            )
        )
    }
}

function resolveRatioFromPointer(event) {
    const node = rootRef.value
    if (!(node instanceof HTMLElement)) return null
    const rect = node.getBoundingClientRect()
    const geometry = trackRect.value
    if (isVertical.value) {
        if (rect.height <= 0 || geometry.height <= 0) return null
        const y = Number(event?.clientY || 0) - rect.top
        return clampUnit(1 - (y - geometry.y) / geometry.height)
    }
    if (rect.width <= 0 || geometry.width <= 0) return null
    const x = Number(event?.clientX || 0) - rect.left
    return clampUnit((x - geometry.x) / geometry.width)
}

function resolveThumbHotByPointerRatio(ratio) {
    if (ratio === null || rangeValue.value <= 0) return false
    const hitRadius = Math.max(8, Number(props.thumbHitRadius || 14))
    const geometry = trackRect.value
    if (isVertical.value) {
        const trackHeight = Math.max(1, Number(geometry.height || 1))
        return Math.abs(Number(ratio) - Number(visualRatio.value || 0)) * trackHeight <= hitRadius
    }
    const trackWidth = Math.max(1, Number(geometry.width || 1))
    return Math.abs(Number(ratio) - Number(visualRatio.value || 0)) * trackWidth <= hitRadius
}

function emitValue(value) {
    const normalized = normalizeToStep(value)
    animatedValue.value = normalized
    emit('update:modelValue', normalized)
}

function updateFromRatio(ratio) {
    if (ratio === null) return
    emitValue(valueFromRatio(ratio))
}

function flushPendingDragRatio() {
    if (pendingDragRatio === null) return
    const ratio = pendingDragRatio
    pendingDragRatio = null
    updateFromRatio(ratio)
}

function scheduleDragRatioUpdate(ratio) {
    pendingDragRatio = ratio
    if (dragFrameId || typeof window === 'undefined') return
    dragFrameId = window.requestAnimationFrame(() => {
        dragFrameId = 0
        flushPendingDragRatio()
    })
}

function cancelDragRatioUpdate() {
    pendingDragRatio = null
    if (!dragFrameId || typeof window === 'undefined') return
    window.cancelAnimationFrame(dragFrameId)
    dragFrameId = 0
}

function stopPlayheadAnimation() {
    if (!playheadFrameId || typeof window === 'undefined') return
    window.cancelAnimationFrame(playheadFrameId)
    playheadFrameId = 0
    playheadLastTs = 0
}

function stopInteractionAnimation() {
    if (!interactionFrameId || typeof window === 'undefined') return
    window.cancelAnimationFrame(interactionFrameId)
    interactionFrameId = 0
}

function ensureInteractionAnimation() {
    const target = dragging.value ? 1.14 : 1
    const duration = getAppTransitionDuration(2 / 5)
    if (!duration || typeof window === 'undefined' || typeof window.requestAnimationFrame !== 'function') {
        stopInteractionAnimation()
        interactionTarget = target
        interactionScale.value = target
        queueCanvasDraw()
        return
    }
    if (interactionTarget === target) return
    stopInteractionAnimation()
    interactionTarget = target
    const initialScale = interactionScale.value
    let startTime = null
    const animate = (timestamp) => {
        if (startTime === null) startTime = timestamp
        const progress = Math.min(1, (timestamp - startTime) / duration)
        const eased = 1 - (1 - progress) ** 3
        interactionScale.value = initialScale + (target - initialScale) * eased
        queueCanvasDraw()
        interactionFrameId = progress < 1 ? window.requestAnimationFrame(animate) : 0
    }
    interactionFrameId = window.requestAnimationFrame(animate)
}

function syncAnimatedValue(force = false) {
    const target = clampNumber(currentValue.value, minValue.value, maxValue.value)
    if (!props.animateWhenPlaying) {
        animatedValue.value = target
        return
    }
    if (force || !props.isPlaying || dragging.value || keyboardSeeking.value) {
        animatedValue.value = target
        return
    }
    const drift = Math.abs(target - Number(animatedValue.value || 0))
    const syncDrift = Math.max(0.01, Number(props.syncDriftSec || 0.35))
    if (drift >= syncDrift) {
        animatedValue.value = target
    }
}

function animatePlayhead(timestamp) {
    if (
        !props.animateWhenPlaying ||
        !props.isPlaying ||
        dragging.value ||
        keyboardSeeking.value ||
        rangeValue.value <= 0
    ) {
        stopPlayheadAnimation()
        return
    }
    const ts = Number(timestamp || 0)
    if (!playheadLastTs) playheadLastTs = ts
    const deltaSec = Math.max(0, Math.min(0.1, (ts - playheadLastTs) / 1000))
    playheadLastTs = ts
    const nextValue = Number(animatedValue.value || 0) + deltaSec * getPlaybackRate()
    const bounded = clampNumber(nextValue, minValue.value, maxValue.value)
    animatedValue.value = bounded
    queueCanvasDraw()
    if (bounded >= maxValue.value - 0.0001) {
        stopPlayheadAnimation()
        return
    }
    playheadFrameId = window.requestAnimationFrame(animatePlayhead)
}

function ensurePlayheadAnimation() {
    if (
        typeof window === 'undefined' ||
        typeof window.requestAnimationFrame !== 'function' ||
        !props.animateWhenPlaying
    ) {
        stopPlayheadAnimation()
        return
    }
    if (!props.isPlaying || dragging.value || keyboardSeeking.value || rangeValue.value <= 0) {
        stopPlayheadAnimation()
        return
    }
    if (playheadFrameId) return
    playheadLastTs = 0
    playheadFrameId = window.requestAnimationFrame(animatePlayhead)
}

function drawCanvas() {
    if (!props.showCanvas || typeof props.drawFn !== 'function') return
    const canvas = canvasRef.value
    if (!(canvas instanceof HTMLCanvasElement)) return

    const cssWidth = Math.max(1, Math.floor(Number(rootWidth.value || canvas.clientWidth || 1)))
    const cssHeight = Math.max(1, Math.floor(Number(rootHeight.value || canvas.clientHeight || 1)))
    const dpr = Math.max(1, Math.min(2, Number(globalThis.devicePixelRatio || 1)))
    const targetWidth = Math.floor(cssWidth * dpr)
    const targetHeight = Math.floor(cssHeight * dpr)
    if (canvas.width !== targetWidth || canvas.height !== targetHeight) {
        canvas.width = targetWidth
        canvas.height = targetHeight
    }
    const ctx = canvas.getContext('2d')
    if (!ctx) return
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0)
    ctx.clearRect(0, 0, cssWidth, cssHeight)

    props.drawFn({
        ctx,
        width: cssWidth,
        height: cssHeight,
        dpr,
        rootElement: rootRef.value,
        canvasElement: canvas,
        trackRect: trackRect.value,
        minValue: minValue.value,
        maxValue: maxValue.value,
        currentValue: currentValue.value,
        currentRatio: currentRatio.value,
        visualValue: visualValue.value,
        visualRatio: visualRatio.value,
        hoverActive: hoverActive.value,
        hoverRatio: hoverRatio.value,
        hoverValue: hoverActive.value ? hoverValue.value : null,
        isDragging: dragging.value,
        interactionScale: interactionScale.value,
        isVertical: isVertical.value
    })
}

function queueCanvasDraw() {
    if (!props.showCanvas || typeof props.drawFn !== 'function') return
    if (typeof window === 'undefined' || typeof window.requestAnimationFrame !== 'function') {
        drawCanvas()
        return
    }
    if (drawFrameId) return
    drawFrameId = window.requestAnimationFrame(() => {
        drawFrameId = 0
        drawCanvas()
    })
}

function cancelCanvasDraw() {
    if (!drawFrameId || typeof window === 'undefined') return
    window.cancelAnimationFrame(drawFrameId)
    drawFrameId = 0
}

function beginInteraction() {
    if (dragging.value) return
    dragging.value = true
    ensureInteractionAnimation()
    stopPlayheadAnimation()
    emit('interaction-start')
}

function endInteraction() {
    if (!dragging.value) return
    dragging.value = false
    ensureInteractionAnimation()
    emit('interaction-end')
    syncAnimatedValue(true)
    ensurePlayheadAnimation()
}

function beginKeyboardInteraction() {
    if (!props.keyboardInteraction || keyboardSeeking.value) return
    keyboardSeeking.value = true
    stopPlayheadAnimation()
    emit('interaction-start')
}

function endKeyboardInteraction() {
    if (!keyboardSeeking.value) return
    keyboardSeeking.value = false
    emit('interaction-end')
    syncAnimatedValue(true)
    ensurePlayheadAnimation()
}

function onPointerDown(event) {
    if (props.disabled) return
    if (String(event?.pointerType || '').toLowerCase() === 'mouse') {
        const button = Number(event?.button)
        if (Number.isFinite(button) && button !== 0) return
    }
    refreshMetrics()
    const ratio = resolveRatioFromPointer(event)
    if (ratio === null) return
    thumbHot.value = resolveThumbHotByPointerRatio(ratio)
    if (isThumbOnlyInteraction.value && !thumbHot.value) {
        emitHoverState(true, ratio)
        return
    }
    beginInteraction()
    const node = rootRef.value
    if (props.pointerCapture && node && typeof node.setPointerCapture === 'function') {
        try {
            node.setPointerCapture(event.pointerId)
        } catch {
            // Ignore pointer-capture failures.
        }
    }
    updateFromRatio(ratio)
    emitHoverState(true, ratio)
}

function onPointerMove(event) {
    if (props.disabled) return
    const ratio = resolveRatioFromPointer(event)
    if (ratio === null) return
    thumbHot.value = resolveThumbHotByPointerRatio(ratio)
    emitHoverState(true, ratio)
    if (!dragging.value) return
    scheduleDragRatioUpdate(ratio)
}

function onPointerUp(event) {
    if (!dragging.value) return
    flushPendingDragRatio()
    cancelDragRatioUpdate()
    const node = rootRef.value
    if (props.pointerCapture && node && typeof node.releasePointerCapture === 'function') {
        try {
            node.releasePointerCapture(event?.pointerId)
        } catch {
            // Ignore pointer-release failures.
        }
    }
    endInteraction()
}

function onPointerLeave() {
    if (dragging.value) return
    clearHoverState()
}

function isSeekKeyboardEvent(event) {
    const key = String(event?.key || '')
    const code = String(event?.code || '')
    return (
        key === 'ArrowLeft' ||
        key === 'ArrowRight' ||
        key === 'ArrowUp' ||
        key === 'ArrowDown' ||
        key === 'Home' ||
        key === 'End' ||
        key === 'PageUp' ||
        key === 'PageDown' ||
        code === 'ArrowLeft' ||
        code === 'ArrowRight' ||
        code === 'ArrowUp' ||
        code === 'ArrowDown' ||
        code === 'Home' ||
        code === 'End' ||
        code === 'PageUp' ||
        code === 'PageDown'
    )
}

function onKeyDown(event) {
    if (props.disabled) return
    const key = String(event?.key || '')
    const code = String(event?.code || '')
    const isArrowLeft = key === 'ArrowLeft' || code === 'ArrowLeft'
    const isArrowRight = key === 'ArrowRight' || code === 'ArrowRight'
    const isArrowDown = key === 'ArrowDown' || code === 'ArrowDown'
    const isArrowUp = key === 'ArrowUp' || code === 'ArrowUp'
    const isPageDown = key === 'PageDown' || code === 'PageDown'
    const isPageUp = key === 'PageUp' || code === 'PageUp'
    const isHome = key === 'Home' || code === 'Home'
    const isEnd = key === 'End' || code === 'End'
    let next = currentValue.value
    const keyboardStep = getKeyboardStep()
    const pageStep = getPageStep()
    if (isArrowLeft || isArrowDown) next -= keyboardStep
    else if (isArrowRight || isArrowUp) next += keyboardStep
    else if (isPageDown) next -= pageStep
    else if (isPageUp) next += pageStep
    else if (isHome) next = minValue.value
    else if (isEnd) next = maxValue.value
    else return
    event.preventDefault()
    if (props.keyboardInteraction) beginKeyboardInteraction()
    emitValue(next)
}

function onKeyUp(event) {
    if (!props.keyboardInteraction || !keyboardSeeking.value) return
    if (!isSeekKeyboardEvent(event)) return
    endKeyboardInteraction()
}

function onBlur() {
    if (dragging.value) {
        flushPendingDragRatio()
        cancelDragRatioUpdate()
        endInteraction()
    }
    if (keyboardSeeking.value) {
        endKeyboardInteraction()
    }
    thumbHot.value = false
}

function onWheel(event) {
    if (props.disabled) return
    const configuredWheelStep = Number(props.wheelStep || 0)
    if (!Number.isFinite(configuredWheelStep) || configuredWheelStep <= 0) return
    const deltaY = Number(event?.deltaY || 0)
    const deltaX = Number(event?.deltaX || 0)
    if (!deltaY && !deltaX) return
    event.preventDefault()
    const sliderStep = Number(stepValue.value || 0)
    const wheelStep =
        Number.isFinite(sliderStep) && sliderStep > 0
            ? Math.max(sliderStep, configuredWheelStep)
            : configuredWheelStep
    const dominantDelta = Math.abs(deltaY) >= Math.abs(deltaX) ? deltaY : deltaX
    const direction = dominantDelta > 0 ? -1 : 1
    const next = normalizeToStep(Number(currentValue.value || 0) + direction * wheelStep)
    emit('interaction-start')
    emitValue(next)
    emit('interaction-end')
}

function onContextMenu(event) {
    event?.preventDefault?.()
    event?.stopPropagation?.()
}

watch(
    () => [props.modelValue, props.min, props.max],
    () => {
        syncAnimatedValue(true)
        queueCanvasDraw()
    },
    { immediate: true }
)

watch(
    () => [
        props.isPlaying,
        props.playbackRate,
        props.animateWhenPlaying,
        dragging.value,
        keyboardSeeking.value,
        props.syncDriftSec
    ],
    () => {
        syncAnimatedValue()
        ensurePlayheadAnimation()
    }
)

watch(
    () => dragging.value,
    () => {
        ensureInteractionAnimation()
    }
)

watch(
    () => [
        visualValue.value,
        currentValue.value,
        hoverActive.value,
        hoverRatio.value,
        hoverValue.value,
        isVertical.value,
        rootWidth.value,
        rootHeight.value,
        insetX.value,
        insetY.value,
        props.drawFn,
        props.showCanvas,
        ...(Array.isArray(props.drawDeps) ? props.drawDeps : [])
    ],
    () => queueCanvasDraw(),
    { deep: true }
)

watch(
    () => [props.insetXVar, props.insetYVar, props.defaultInsetX, props.defaultInsetY],
    () => {
        refreshMetrics()
        queueCanvasDraw()
    }
)

onMounted(() => {
    refreshMetrics()
    if (typeof ResizeObserver === 'function' && rootRef.value instanceof HTMLElement) {
        resizeObserver = new ResizeObserver(() => {
            refreshMetrics()
            queueCanvasDraw()
        })
        resizeObserver.observe(rootRef.value)
    }
    syncAnimatedValue(true)
    interactionScale.value = dragging.value ? 1.14 : 1
    queueCanvasDraw()
})

onUnmounted(() => {
    cancelDragRatioUpdate()
    cancelCanvasDraw()
    stopPlayheadAnimation()
    stopInteractionAnimation()
    clearHoverState()
    if (resizeObserver) {
        resizeObserver.disconnect()
        resizeObserver = null
    }
})
</script>

<template>
    <div
        ref="rootRef"
        class="canvas-range-base u__s"
        :class="{
            'is-disabled': disabled,
            'is-dragging': dragging,
            'is-keyboard-seeking': keyboardSeeking,
            'is-thumb-hot': thumbHot
        }"
        role="slider"
        :tabindex="disabled ? -1 : tabIndex"
        :aria-label="ariaLabel || undefined"
        :aria-valuemin="minValue"
        :aria-valuemax="maxValue"
        :aria-valuenow="currentValue"
        :aria-valuetext="ariaValueText || undefined"
        @pointerdown="onPointerDown"
        @pointermove="onPointerMove"
        @pointerup="onPointerUp"
        @pointercancel="onPointerUp"
        @pointerleave="onPointerLeave"
        @keydown="onKeyDown"
        @keyup="onKeyUp"
        @blur="onBlur"
        @wheel="onWheel"
        @contextmenu="onContextMenu"
    >
        <canvas
            v-if="showCanvas"
            ref="canvasRef"
            class="canvas-range-base-canvas"
            :class="canvasClass"
            :width="canvasWidth"
            :height="canvasHeight"
            aria-hidden="true"
        />
        <slot
            :track-rect="trackRect"
            :is-vertical="isVertical"
            :is-dragging="dragging"
            :is-keyboard-seeking="keyboardSeeking"
            :visual-value="visualValue"
            :visual-ratio="visualRatio"
            :current-value="currentValue"
            :current-ratio="currentRatio"
            :hover-active="hoverActive"
            :hover-ratio="hoverRatio"
            :hover-value="hoverValue"
        />
    </div>
</template>
