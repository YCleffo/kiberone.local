<script setup>
import { computed, useId } from 'vue'

const props = defineProps({
    modelValue: {
        type: [String, Number, Boolean],
        required: true
    },
    options: {
        type: Array,
        required: true // Array of { value, label }
    },
    name: {
        type: String,
        default: ''
    },
    disabled: {
        type: Boolean,
        default: false
    },
    gapClass: {
        type: String,
        default: 'g12'
    },
    inputClass: {
        type: [String, Array, Object],
        default: ''
    }
})

defineEmits(['update:modelValue'])

const generatedId = useId()
const groupName = computed(() => props.name || `radio-group-${generatedId}`)
const radioId = (value) => `${groupName.value}-${String(value).replace(/[^a-zA-Z0-9_-]/g, '-')}`
</script>

<template>
    <div class="f radio-group-container" :class="[gapClass]" role="radiogroup">
        <label
            v-for="option in options"
            :key="option.value"
            :for="option.id || radioId(option.value)"
            class="btn-radio w-100"
            :class="[option.class, { selected: modelValue === option.value }]"
        >
            <input
                :id="option.id || radioId(option.value)"
                type="radio"
                :class="inputClass"
                :name="groupName"
                :value="option.value"
                :checked="modelValue === option.value"
                :disabled="disabled || option.disabled"
                :aria-label="option.ariaLabel"
                @change="$emit('update:modelValue', option.value)"
            />
            <span class="f faic g12 option-content">
                <slot
                    name="option"
                    :option="option"
                    :selected="modelValue === option.value"
                >
                    <span>{{ option.label }}</span>
                    <span class="radio-circle-box relative f faic fjcc" aria-hidden="true">
                        <span class="radio-circle-outer" />
                        <span
                            class="radio-circle-inner"
                            :class="{ active: modelValue === option.value }"
                        />
                    </span>
                </slot>
            </span>
        </label>
    </div>
</template>
<style scoped>
.btn-radio {
    position: relative;
    cursor: pointer;
}

.btn-radio input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
}

.btn-radio:has(input:focus-visible) {
    outline: 2px solid var(--focus-ring-color);
    outline-offset: 2px;
}

.btn-radio:has(input:disabled) {
    opacity: 0.65;
    cursor: not-allowed;
}

.radio-circle-box {
    width: 20px;
    height: 20px;
    flex-shrink: 0;
}

.radio-circle-outer {
    width: 20px;
    height: 20px;
    border-radius: 100%;
    box-sizing: border-box;
    display: block;
    box-shadow: inset 0 0 0 2px var(--interactive-color);
}

.radio-circle-inner {
    position: absolute;
    top: 5px;
    left: 5px;
    width: 10px;
    height: 10px;
    border-radius: 100%;
    background-color: var(--interactive-color);
    opacity: 0;
    transform: scale(0.3);
    transition:
        opacity var(--motion-duration-standard) var(--motion-ease-material),
        transform var(--motion-duration-standard) var(--motion-ease-material);
}

.radio-circle-inner.active {
    opacity: 1;
    transform: scale(1);
}
</style>
