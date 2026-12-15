<script setup>
defineOptions({ inheritAttrs: false })

defineProps({
    id: {
        type: String,
        required: true
    },
    name: {
        type: String,
        required: true
    },
    modelValue: {
        type: [String, Number],
        default: 0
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
    inputClass: {
        type: [String, Array, Object],
        default: ''
    },
    ariaLabel: {
        type: String,
        required: true
    },
    progress: {
        type: [String, Number],
        default: null
    }
})

const emit = defineEmits(['update:modelValue', 'input', 'interaction-start', 'interaction-end'])

const handleInput = (event) => {
    emit('update:modelValue', event.target.value)
    emit('input', event)
}
</script>

<template>
    <input
        v-bind="$attrs"
        :id="id"
        :name="name"
        type="range"
        :min="min"
        :max="max"
        :step="step"
        :value="modelValue"
        :class="inputClass"
        :aria-label="ariaLabel"
        :style="progress !== null ? { '--progress': `${progress}%` } : null"
        @input="handleInput"
        @mousedown="emit('interaction-start')"
        @mouseup="emit('interaction-end')"
        @touchstart="emit('interaction-start')"
        @touchend="emit('interaction-end')"
    />
</template>
