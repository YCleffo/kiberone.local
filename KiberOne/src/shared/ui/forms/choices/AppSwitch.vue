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
const computedName = computed(
    () => props.name || (props.id ? props.id.replaceAll('-', '_') : undefined)
)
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
            v-if="
                (label || description || $slots.default || $slots.label) && labelPosition === 'left'
            "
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
            :class="[`app-switch--${size}`, modelValue ? 'app-switch--checked' : '']"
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
            v-if="
                (label || description || $slots.default || $slots.label) &&
                labelPosition === 'right'
            "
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


<style scoped>
.app-switch-wrapper {
    display: inline-flex;
    align-items: center;
    gap: var(--gap-12);
    cursor: pointer;
    user-select: none;
}

.app-switch-wrapper--disabled {
    opacity: 0.5;
    cursor: not-allowed;
    pointer-events: none;
}

.app-switch {
    position: relative;
    display: inline-flex;
    align-items: center;
    box-sizing: border-box;
    padding: var(--padding-6);
    border-radius: var(--ui-pill-radius);
    background-color: var(--surface-control);
    box-shadow: 0 0 0 1px var(--border-control) inset;
    cursor: pointer;
    outline: none;
    transition:
        background-color var(--motion-duration-moderate) var(--motion-ease-material),
        box-shadow var(--motion-duration-moderate) var(--motion-ease-material);
    flex-shrink: 0;
}

.app-switch:focus-visible {
    outline: 2px solid var(--focus-ring-color);
    outline-offset: 2px;
}

.app-switch--checked {
    background-color: var(--interactive-color);
    box-shadow: 0 0 0 1px var(--transparent) inset;
}

.app-switch__thumb {
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: var(--text-secondary);
    border-radius: 100%;
    box-shadow: 0 2px 4px var(--black-solid-mutted-25);
    transition: transform var(--motion-duration-moderate) var(--motion-ease-material);
    transform: translateX(0);
}

.app-switch--checked .app-switch__thumb {
    background-color: var(--text-on-interactive);
}

.app-switch--sm {
    width: 36px;
    height: var(--badge-size-sm);
    padding: var(--padding-2);
}
.app-switch--sm .app-switch__thumb {
    width: 16px;
    height: 16px;
}
.app-switch--sm.app-switch--checked .app-switch__thumb {
    transform: translateX(16px);
}

.app-switch--md {
    width: 46px;
    height: var(--badge-size-md);
    padding: var(--padding-3);
}
.app-switch--md .app-switch__thumb {
    width: var(--badge-size-sm);
    height: var(--badge-size-sm);
}
.app-switch--md.app-switch--checked .app-switch__thumb {
    transform: translateX(var(--badge-size-sm));
}

.app-switch--lg {
    width: var(--avatar-size-lg);
    height: 32px;
    padding: var(--padding-3);
}
.app-switch--lg .app-switch__thumb {
    width: var(--badge-size-md);
    height: var(--badge-size-md);
}
.app-switch--lg.app-switch--checked .app-switch__thumb {
    transform: translateX(24px);
}

.app-switch__label {
    font-size: var(--font-size-14);
    color: var(--text-primary);
    font-weight: 500;
}

.app-switch__description {
    font-size: var(--font-size-12);
    color: var(--interactive-color);
    opacity: 0.75;
}
</style>
