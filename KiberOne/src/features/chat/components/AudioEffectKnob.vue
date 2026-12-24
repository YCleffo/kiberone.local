<script setup>
import { computed, ref } from 'vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'

const props = defineProps({
    label: { type: String, required: true },
    modelValue: { type: Number, required: true },
    min: { type: Number, required: true },
    max: { type: Number, required: true },
    step: { type: Number, required: true },
    defaultValue: { type: Number, required: true },
    displayValue: { type: String, required: true },
    disabled: { type: Boolean, default: false }
})
const emit = defineEmits(['update:modelValue'])
const dial = ref(null)
const angle = computed(() => (props.modelValue - props.min) / Math.max(props.step, props.max - props.min) * 270)

let drag = null

function update(value) {
    const stepped = props.min + Math.round((Number(value) - props.min) / props.step) * props.step
    emit('update:modelValue', Math.min(props.max, Math.max(props.min, Number(stepped.toFixed(5)))))
}

function startDrag(event) {
    if (props.disabled || event.button !== 0 || drag) return
    dial.value.querySelector('input')?.focus({ preventScroll: true })
    dial.value.setPointerCapture(event.pointerId)
    drag = {
        id: event.pointerId,
        x: event.clientX,
        y: event.clientY,
        value: props.modelValue
    }
}

function moveDrag(event) {
    if (props.disabled || drag?.id !== event.pointerId) return
    const distance = (event.clientX - drag.x) + (drag.y - event.clientY)
    update(drag.value + distance * (props.max - props.min) / (event.shiftKey ? 1000 : 160))
}

function stopDrag() {
    drag = null
}
</script>

<template>
    <div class="audio-effect-knob g2" :class="{ 'is-disabled': disabled }">
        <span>{{ label }}</span>
        <div
            ref="dial"
            class="audio-effect-knob__dial u__s"
            :style="{ '--knob-angle': `${angle}deg` }"
            @pointerdown.prevent="startDrag"
            @pointermove="moveDrag"
            @pointerup="stopDrag"
            @pointercancel="stopDrag"
            @lostpointercapture="stopDrag"
            @dblclick.prevent="!disabled && update(defaultValue)"
        >
            <div class="audio-effect-knob__cap" aria-hidden="true" />
            <AppSlider
                :model-value="modelValue"
                :min="min"
                :max="max"
                :step="step"
                :disabled="disabled"
                :aria-label="label"
                :aria-valuetext="displayValue"
                @update:model-value="update"
            />
        </div>
        <strong>{{ displayValue }}</strong>
    </div>
</template>

<style scoped>
.audio-effect-knob {
    display: grid;
    justify-items: center;
    align-content: start;
    min-width: 0;
    text-align: center;
    font-size: var(--font-size-11);
}

.audio-effect-knob > span {
    line-height: 1.2;
    overflow-wrap: anywhere;
}

.audio-effect-knob strong {
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.audio-effect-knob__dial {
    --knob-angle: 0deg;
    position: relative;
    display: grid;
    place-items: center;
    width: 42px;
    height: 42px;
    border-radius: 100%;
    background: conic-gradient(from 225deg, var(--interactive-color) var(--knob-angle), var(--surface-selected) var(--knob-angle) 270deg, var(--transparent) 270deg);
    touch-action: none;
    cursor: ns-resize;
}

.audio-effect-knob__cap {
    position: relative;
    width: 32px;
    height: 32px;
    border-radius: 100%;
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--border-control);
    transform: rotate(calc(var(--knob-angle) - 135deg));
}

.audio-effect-knob__cap::after {
    content: '';
    position: absolute;
    top: 3px;
    left: calc(50% - 1px);
    width: 2px;
    height: 9px;
    background: var(--interactive-color);
    border-radius: var(--ui-pill-radius);
}

.audio-effect-knob__dial .app-slider {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    margin: 0;
    opacity: 0;
    cursor: inherit;
}

.audio-effect-knob__dial:has(:focus-visible) {
    outline: 2px solid var(--focus-ring-color);
    outline-offset: 2px;
}

.audio-effect-knob.is-disabled {
    opacity: 0.45;
}

.audio-effect-knob.is-disabled .audio-effect-knob__dial {
    cursor: default;
    touch-action: auto;
}
</style>
