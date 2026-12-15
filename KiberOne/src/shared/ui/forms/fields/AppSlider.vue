<script setup>
import { computed, useId } from 'vue'

const props = defineProps({
    id: {
        type: String,
        default: ''
    },
    name: {
        type: String,
        default: ''
    },
    modelValue: {
        type: [String, Number],
        default: 0
    },
    modelModifiers: {
        type: Object,
        default: () => ({})
    },
    min: {
        type: [String, Number],
        default: 0
    },
    max: {
        type: [String, Number],
        default: 100
    },
    step: {
        type: [String, Number],
        default: 1
    },
    disabled: {
        type: Boolean,
        default: false
    },
    ariaLabel: {
        type: String,
        default: ''
    }
})

const emit = defineEmits([
    'update:modelValue',
    'input',
    'change',
    'interaction-start',
    'interaction-end'
])

const generatedId = useId()
const sliderId = computed(() => props.id || `app-slider-${generatedId}`)
const sliderName = computed(() => props.name || sliderId.value.replace(/-/g, '_'))

const numericMin = computed(() => {
    const value = Number(props.min)
    return Number.isFinite(value) ? value : 0
})

const numericMax = computed(() => {
    const value = Number(props.max)
    return Number.isFinite(value) ? value : numericMin.value + 100
})

const progress = computed(() => {
    const range = numericMax.value - numericMin.value
    if (range <= 0) return '0%'
    const value = Number(props.modelValue)
    if (!Number.isFinite(value)) return '0%'
    const percent = ((value - numericMin.value) / range) * 100
    return `${Math.min(100, Math.max(0, percent))}%`
})

const handleInput = (event) => {
    const raw = event.target.value
    const nextValue = props.modelModifiers?.number ? Number(raw) : raw
    emit('update:modelValue', nextValue)
    emit('input', event)
}

const handleChange = (event) => {
    emit('change', event)
}
</script>

<template>
    <input
        :id="sliderId"
        :name="sliderName"
        type="range"
        class="app-slider"
        :min="min"
        :max="max"
        :step="step"
        :value="modelValue"
        :disabled="disabled"
        :aria-label="ariaLabel || undefined"
        :style="{ '--progress': progress }"
        @input="handleInput"
        @change="handleChange"
        @mousedown="emit('interaction-start')"
        @mouseup="emit('interaction-end')"
        @touchstart="emit('interaction-start')"
        @touchend="emit('interaction-end')"
    />
</template>
