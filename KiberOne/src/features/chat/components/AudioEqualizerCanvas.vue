<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({
    bands: { type: Array, required: true },
    modelValue: { type: Array, required: true },
    min: { type: Number, required: true },
    max: { type: Number, required: true },
    disabled: { type: Boolean, default: false }
})
const emit = defineEmits(['update:modelValue'])
const canvas = ref(null)
const selected = ref(0)
const activeBand = computed(() => props.bands[selected.value])
const activeGain = computed(() => props.modelValue[selected.value] || 0)
const activeLabel = computed(() => `${activeBand.value?.frequency || ''} Гц · ${activeGain.value > 0 ? '+' : ''}${activeGain.value.toFixed(1)} дБ`)

let frame = 0
let resizeObserver
let themeObserver
let pointerId = null
let lastPoint = null
let dragGains = null

const clamp = (value, min, max) => Math.min(max, Math.max(min, value))
const roundGain = (value) => Math.round(clamp(value, props.min, props.max) * 10) / 10

function layout(width, height) {
    const left = width >= 480 ? 30 : 22
    const right = width - 4
    const top = 14
    const bottom = height - 23
    return { left, right, top, bottom, column: (right - left) / Math.max(1, props.bands.length) }
}

function draw() {
    frame = 0
    const element = canvas.value
    if (!element) return
    const { width, height } = element.getBoundingClientRect()
    if (!width || !height) return
    const pixelRatio = window.devicePixelRatio || 1
    const backingWidth = Math.round(width * pixelRatio)
    const backingHeight = Math.round(height * pixelRatio)
    if (element.width !== backingWidth) element.width = backingWidth
    if (element.height !== backingHeight) element.height = backingHeight
    const ctx = element.getContext('2d')
    if (!ctx) return
    ctx.setTransform(pixelRatio, 0, 0, pixelRatio, 0, 0)
    ctx.clearRect(0, 0, width, height)

    const styles = getComputedStyle(element)
    const accent = styles.getPropertyValue('--interactive-color').trim()
    const muted = styles.getPropertyValue('--text-secondary').trim()
    const grid = styles.getPropertyValue('--divider-color').trim()
    const track = styles.getPropertyValue('--surface-selected').trim()
    const { left, right, top, bottom, column } = layout(width, height)
    const y = (gain) => top + (props.max - gain) / (props.max - props.min) * (bottom - top)
    const zero = y(0)

    ctx.font = `10px ${styles.fontFamily}`
    ctx.textBaseline = 'middle'
    ctx.textAlign = 'right'
    for (const gain of [props.max, props.max / 2, 0, props.min / 2, props.min]) {
        const row = y(gain)
        ctx.fillStyle = muted
        if (gain === props.max || gain === 0 || gain === props.min) {
            ctx.fillText(gain > 0 ? `+${gain}` : String(gain), left - 5, row)
        }
        ctx.strokeStyle = gain === 0 ? accent : grid
        ctx.globalAlpha = gain === 0 ? 0.65 : 0.75
        ctx.beginPath()
        ctx.moveTo(left, row)
        ctx.lineTo(right, row)
        ctx.stroke()
    }

    ctx.globalAlpha = props.disabled ? 0.35 : 1
    ctx.textAlign = 'center'
    const barWidth = Math.max(3, Math.min(20, column * 0.63))
    const labelStride = Math.max(1, Math.ceil(27 / column))
    props.bands.forEach((band, index) => {
        const x = left + column * (index + 0.5)
        const gain = Number(props.modelValue[index] || 0)
        const valueY = y(gain)
        ctx.fillStyle = track
        ctx.fillRect(x - barWidth / 2, top, barWidth, bottom - top)
        ctx.fillStyle = accent
        ctx.fillRect(x - barWidth / 2, Math.min(zero, valueY), barWidth, Math.max(2, Math.abs(zero - valueY)))
        ctx.fillRect(x - barWidth / 2, valueY - 1.5, barWidth, 3)
        if (index === selected.value) {
            ctx.strokeStyle = accent
            ctx.strokeRect(x - barWidth / 2 - 1, top, barWidth + 2, bottom - top)
        }
        if (index % labelStride === 0 || (index === props.bands.length - 1 && labelStride === 1)) {
            ctx.fillStyle = index === selected.value ? accent : muted
            ctx.fillText(band.label, x, height - 9)
        }
    })
    ctx.globalAlpha = 1
}

function scheduleDraw() {
    if (!frame) frame = requestAnimationFrame(draw)
}

function pointAt(event) {
    const rect = canvas.value.getBoundingClientRect()
    const { left, top, bottom, column } = layout(rect.width, rect.height)
    return {
        index: clamp(Math.floor((event.clientX - rect.left - left) / column), 0, props.bands.length - 1),
        gain: roundGain(props.max - (event.clientY - rect.top - top) / (bottom - top) * (props.max - props.min))
    }
}

function paint(point) {
    const next = [...(dragGains || props.modelValue)]
    const previous = lastPoint || point
    const distance = Math.abs(point.index - previous.index)
    const direction = Math.sign(point.index - previous.index)
    for (let offset = 0; offset <= distance; offset += 1) {
        const fraction = distance ? offset / distance : 1
        next[previous.index + offset * direction] = roundGain(previous.gain + (point.gain - previous.gain) * fraction)
    }
    selected.value = point.index
    lastPoint = point
    if (pointerId !== null) dragGains = next
    emit('update:modelValue', next)
}

function startDraw(event) {
    if (props.disabled || event.button !== 0 || pointerId !== null) return
    canvas.value.focus({ preventScroll: true })
    pointerId = event.pointerId
    dragGains = [...props.modelValue]
    canvas.value.setPointerCapture(pointerId)
    lastPoint = null
    paint(pointAt(event))
}

function moveDraw(event) {
    if (props.disabled) return
    const point = pointAt(event)
    if (pointerId === event.pointerId) paint(point)
    else selected.value = point.index
}

function stopDraw() {
    pointerId = null
    lastPoint = null
    dragGains = null
}

function resetBand(event) {
    if (props.disabled) return
    const { index } = pointAt(event)
    stopDraw()
    paint({ index, gain: 0 })
    stopDraw()
}

function handleKey(event) {
    if (props.disabled) return
    const directions = { ArrowLeft: -1, ArrowRight: 1 }
    if (event.key in directions) {
        event.preventDefault()
        selected.value = clamp(selected.value + directions[event.key], 0, props.bands.length - 1)
        return
    }
    const values = {
        ArrowUp: activeGain.value + (event.shiftKey ? 1 : 0.1),
        ArrowDown: activeGain.value - (event.shiftKey ? 1 : 0.1),
        Home: props.min,
        End: props.max,
        Delete: 0
    }
    if (!(event.key in values)) return
    event.preventDefault()
    stopDraw()
    paint({ index: selected.value, gain: values[event.key] })
    stopDraw()
}

watch(() => [props.modelValue, props.disabled, selected.value], scheduleDraw)
onMounted(() => {
    if (typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(scheduleDraw)
        resizeObserver.observe(canvas.value)
    }
    themeObserver = new MutationObserver(scheduleDraw)
    themeObserver.observe(document.documentElement, { attributes: true })
    themeObserver.observe(document.body, { attributes: true })
    scheduleDraw()
})
onBeforeUnmount(() => {
    resizeObserver?.disconnect()
    themeObserver?.disconnect()
    cancelAnimationFrame(frame)
})
</script>

<template>
    <div class="audio-equalizer-graph">
        <div class="audio-equalizer-graph__value">{{ activeLabel }}</div>
        <canvas
            ref="canvas"
            :tabindex="disabled ? -1 : 0"
            role="slider"
            aria-label="Полосы эквалайзера"
            :aria-valuemin="min"
            :aria-valuemax="max"
            :aria-valuenow="activeGain"
            :aria-valuetext="activeLabel"
            :aria-disabled="disabled"
            @pointerdown.prevent="startDraw"
            @pointermove="moveDraw"
            @pointerup="stopDraw"
            @pointercancel="stopDraw"
            @lostpointercapture="stopDraw"
            @contextmenu.prevent.stop="resetBand"
            @keydown="handleKey"
        />
    </div>
</template>

<style scoped>
.audio-equalizer-graph {
    position: relative;
    min-width: 0;
    padding: var(--padding-6);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
}

.audio-equalizer-graph__value {
    text-align: center;
    font-variant-numeric: tabular-nums;
    font-size: var(--font-size-11);
}

canvas {
    display: block;
    width: 100%;
    height: 148px;
    touch-action: none;
    cursor: crosshair;
}

canvas[aria-disabled='true'] {
    cursor: default;
    touch-action: auto;
}

@media (max-width: 768px) {
    canvas {
        height: 118px;
    }
}
</style>
