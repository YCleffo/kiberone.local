<script setup>
import { computed, ref, useId } from 'vue'
import AppSpinner from '@/shared/ui/feedback/status/AppSpinner.vue'

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false
    },
    label: {
        type: String,
        default: ''
    },
    description: {
        type: String,
        default: ''
    },
    labelPosition: {
        type: String,
        default: 'left',
        validator: (val) => ['left', 'right'].includes(val)
    },
    disabled: {
        type: Boolean,
        default: false
    },
    loading: {
        type: Boolean,
        default: false
    },
    size: {
        type: String,
        default: 'md',
        validator: (val) => ['sm', 'md', 'lg'].includes(val)
    },
    color: {
        type: String,
        default: ''
    },
    id: {
        type: String,
        default: null
    },
    name: {
        type: String,
        default: null
    },
    ariaLabel: {
        type: String,
        default: null
    }
})

const emit = defineEmits(['update:modelValue', 'change'])

const buttonRef = ref(null)
const defaultId = useId()
const computedId = computed(() => props.id || `app-switch-${defaultId}`)
const computedName = computed(() => props.name || (props.id ? props.id.replaceAll('-', '_') : undefined))
const computedAriaLabel = computed(() => props.ariaLabel || props.label || 'Переключатель')

const spinnerSize = computed(() => {
    if (props.size === 'sm') return 10
    if (props.size === 'lg') return 16
    return 12
})

const trackStyle = computed(() => {
    if (props.modelValue && props.color) {
        return { backgroundColor: props.color }
    }
    return undefined
})

const toggle = () => {
    if (props.disabled || props.loading) return
    const nextValue = !props.modelValue
    emit('update:modelValue', nextValue)
    emit('change', nextValue)
}

const onKeyDown = (event) => {
    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault()
        toggle()
    }
}

defineExpose({
    toggle,
    focus: () => buttonRef.value?.focus(),
    blur: () => buttonRef.value?.blur(),
    button: buttonRef
})
</script>

<template>
    <div
        class="app-switch-wrapper"
        :class="{
            'app-switch-wrapper--disabled': disabled || loading
        }"
        @click="toggle"
    >
        
        <div
            v-if="(label || description || $slots.default || $slots.label) && labelPosition === 'left'"
            class="f fdc g2"
        >
            <span v-if="label || $slots.label" class="app-switch__label">
                <slot name="label">{{ label }}</slot>
            </span>
            <span v-if="description || $slots.description" class="app-switch__description">
                <slot name="description">{{ description }}</slot>
            </span>
            <slot />
        </div>

        
        <button
            :id="computedId"
            ref="buttonRef"
            type="button"
            role="switch"
            :aria-checked="modelValue"
            :aria-label="computedAriaLabel"
            :disabled="disabled || loading"
            class="app-switch"
            :class="[
                `app-switch--${size}`,
                modelValue ? 'app-switch--checked' : ''
            ]"
            :style="trackStyle"
            v-vibrate
            @keydown="onKeyDown"
            @click.stop="toggle"
        >
            <span class="app-switch__thumb">
                <AppSpinner v-if="loading" :size="spinnerSize" color="var(--main-color)" />
            </span>
        </button>

        
        <input
            v-if="computedName"
            :id="`${computedId}-input`"
            type="checkbox"
            :name="computedName"
            :checked="modelValue"
            class="d__none"
            tabindex="-1"
            aria-hidden="true"
        />

        
        <div
            v-if="(label || description || $slots.default || $slots.label) && labelPosition === 'right'"
            class="f fdc g2"
        >
            <span v-if="label || $slots.label" class="app-switch__label">
                <slot name="label">{{ label }}</slot>
            </span>
            <span v-if="description || $slots.description" class="app-switch__description">
                <slot name="description">{{ description }}</slot>
            </span>
            <slot />
        </div>
    </div>
</template>
