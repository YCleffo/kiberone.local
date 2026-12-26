<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'
import {
    DEFAULT_STROKE_COLOR,
    DRAWING_HEIGHT,
    DRAWING_WIDTH,
    ERASER_RADIUS,
    clearCanvas,
    isPointNearStroke,
    parseStrokes,
    renderStrokes,
    toLogicalPoint
} from '../public/renderStrokes.js'

const props = defineProps({
    modelValue: { type: [Array, String], default: () => [] },
    readonly: Boolean,
    disabled: Boolean
})
const emit = defineEmits(['update:modelValue'])

const PALETTE = [
    '#111111',
    '#868e96',
    '#e03131',
    '#f76707',
    '#f59f00',
    '#2f9e44',
    '#0ca678',
    '#1c7ed6',
    '#3b5bdb',
    '#9c36b5',
    '#e64980',
    '#7f4f24'
]

const canvasRef = ref(null)
const strokes = ref(parseStrokes(props.modelValue))
const color = ref(DEFAULT_STROKE_COLOR)
const customColor = ref(DEFAULT_STROKE_COLOR)
const brushSize = ref(4)
const brushOpacity = ref(1)
const eraserActive = ref(false)

let activeStroke = null
let activePointerId = null
let erasing = false
let frame = null

function cloneStrokes(list) {
    return list.map((stroke) => ({
        ...stroke,
        points: stroke.points.map((point) => [...point])
    }))
}

function emitStrokes() {
    emit('update:modelValue', cloneStrokes(strokes.value))
}

function redraw() {
    const canvas = canvasRef.value
    if (!canvas) return
    const ctx = canvas.getContext('2d')
    if (!ctx) return
    clearCanvas(ctx)
    renderStrokes(ctx, strokes.value)
    if (activeStroke) renderStrokes(ctx, [activeStroke])
}

function scheduleRedraw() {
    if (frame !== null) return
    frame = requestAnimationFrame(() => {
        frame = null
        redraw()
    })
}

watch(strokes, scheduleRedraw, { deep: true })

watch(
    () => props.modelValue,
    (value) => {
        strokes.value = parseStrokes(value)
    }
)

function pointFromEvent(event) {
    const canvas = canvasRef.value
    if (!canvas) return [0, 0]
    return toLogicalPoint(canvas.getBoundingClientRect(), event.clientX, event.clientY)
}

function pickColor(nextColor) {
    color.value = nextColor
    customColor.value = nextColor
    eraserActive.value = false
}

function eraseAt(x, y) {
    const radius = Math.max(ERASER_RADIUS, brushSize.value)
    const next = strokes.value.filter((stroke) => !isPointNearStroke(x, y, stroke, radius))
    if (next.length === strokes.value.length) return
    strokes.value = next
    scheduleRedraw()
}

function onPointerDown(event) {
    if (props.readonly || props.disabled) return
    if (event.pointerType === 'mouse' && event.button !== 0) return
    const canvas = canvasRef.value
    canvas?.setPointerCapture?.(event.pointerId)
    const [x, y] = pointFromEvent(event)
    activePointerId = event.pointerId
    if (eraserActive.value) {
        erasing = true
        eraseAt(x, y)
        return
    }
    activeStroke = {
        color: color.value,
        size: brushSize.value,
        opacity: brushOpacity.value,
        points: [[x, y]]
    }
    redraw()
}

function onPointerMove(event) {
    if (props.readonly || props.disabled || activePointerId !== event.pointerId) return
    const [x, y] = pointFromEvent(event)
    if (eraserActive.value) {
        if (erasing) eraseAt(x, y)
        return
    }
    if (!activeStroke) return
    const last = activeStroke.points.at(-1)
    if (last && Math.hypot(x - last[0], y - last[1]) < 0.5) return
    activeStroke.points.push([x, y])
    scheduleRedraw()
}

function onPointerUp(event) {
    if (activePointerId !== event.pointerId) return
    activePointerId = null
    canvasRef.value?.releasePointerCapture?.(event.pointerId)
    if (eraserActive.value) {
        erasing = false
        emitStrokes()
        return
    }
    if (!activeStroke) return
    const stroke = activeStroke
    activeStroke = null
    strokes.value = [...strokes.value, stroke]
    emitStrokes()
    redraw()
}

function undo() {
    if (!strokes.value.length) return
    strokes.value = strokes.value.slice(0, -1)
    emitStrokes()
    redraw()
}

function clearAll() {
    if (!strokes.value.length) return
    strokes.value = []
    emitStrokes()
    redraw()
}

onMounted(redraw)

onBeforeUnmount(() => {
    if (frame !== null) cancelAnimationFrame(frame)
})
</script>

<template>
    <div class="gartic-canvas-widget f fdc g12">
        <div
            v-if="!readonly"
            class="gartic-canvas-tools f faic g12 fw fjcsb"
            role="toolbar"
            aria-label="Инструменты рисования"
        >
            <div class="gartic-palette f faic g6" role="group" aria-label="Палитра цветов">
                <AppButton
                    v-for="swatch in PALETTE"
                    :key="swatch"
                    type="button"
                    class="gartic-swatch u__s"
                    :class="{ 'gartic-swatch-active': !eraserActive && color === swatch }"
                    :style="{ backgroundColor: swatch }"
                    :aria-label="`Цвет ${swatch}`"
                    :aria-pressed="!eraserActive && color === swatch"
                    @click="pickColor(swatch)"
                />
                <span class="gartic-swatch-custom f faic g6">
                    <input
                        id="gartic-custom-color"
                        name="gartic_custom_color"
                        type="color"
                        :value="customColor"
                        aria-label="Свой цвет кисти"
                        @input="pickColor($event.target.value)"
                    >
                </span>
            </div>
            <div class="gartic-tool f faic g6">
                <label class="gartic-tool-label" for="gartic-brush-size">Толщина</label>
                <AppSlider
                    id="gartic-brush-size"
                    v-model.number="brushSize"
                    :min="1"
                    :max="50"
                    :step="1"
                    aria-label="Толщина кисти"
                />
                <span class="gartic-tool-value">{{ brushSize }}</span>
            </div>
            <div class="gartic-tool f faic g6">
                <label class="gartic-tool-label" for="gartic-brush-opacity">Прозрачность</label>
                <AppSlider
                    id="gartic-brush-opacity"
                    v-model.number="brushOpacity"
                    :min="0.05"
                    :max="1"
                    :step="0.05"
                    aria-label="Прозрачность кисти"
                />
                <span class="gartic-tool-value">{{ Math.round(brushOpacity * 100) }}%</span>
            </div>
            <div class="gartic-tool-actions f faic g6">
                <AppButton
                    variant="outline"
                    size="sm"
                    :aria-pressed="eraserActive"
                    @click="eraserActive = !eraserActive"
                >
                    Ластик
                </AppButton>
                <AppButton
                    variant="outline"
                    size="sm"
                    :disabled="!strokes.length"
                    @click="undo"
                >
                    Отменить
                </AppButton>
                <AppButton
                    variant="outline"
                    size="sm"
                    :disabled="!strokes.length"
                    @click="clearAll"
                >
                    Очистить
                </AppButton>
            </div>
        </div>
        <canvas
            ref="canvasRef"
            :width="DRAWING_WIDTH"
            :height="DRAWING_HEIGHT"
            class="gartic-canvas"
            :aria-label="readonly ? 'Рисунок игрока' : 'Холст для рисования'"
            @pointerdown="onPointerDown"
            @pointermove="onPointerMove"
            @pointerup="onPointerUp"
            @pointercancel="onPointerUp"
        />
    </div>
</template>

<style scoped>
.gartic-canvas-widget {
    min-width: 0;
    width: 100%;
}

.gartic-palette {
    flex-wrap: wrap;
}

.gartic-swatch {
    width: 26px;
    height: 26px;
    flex: 0 0 26px;
    padding: 0;
    cursor: pointer;
    border-radius: var(--ui-radius);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
    transition: box-shadow var(--motion-duration-quick) var(--motion-ease-standard);
}

.gartic-swatch-active {
    box-shadow: inset 0 0 0 2px var(--interactive-color);
}

.gartic-swatch:focus-visible {
    outline: 2px solid var(--focus-ring-color);
    outline-offset: 2px;
}

.gartic-swatch-custom input {
    width: 30px;
    height: 30px;
    padding: 0;
    cursor: pointer;
    background: none;
    border-radius: var(--ui-radius);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.gartic-tool {
    flex: 1 1 180px;
    min-width: 0;
}

.gartic-tool-label {
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    white-space: nowrap;
}

.gartic-tool-value {
    min-width: 38px;
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    text-align: right;
}

.gartic-tool-actions {
    flex-wrap: wrap;
}

.gartic-canvas {
    display: block;
    width: 100%;
    height: auto;
    background: var(--white);
    border-radius: var(--ui-radius);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
    touch-action: none;
    cursor: crosshair;
}

@container page (max-width: 768px) {
    .gartic-canvas-tools {
        gap: var(--gap-6);
    }
}
</style>