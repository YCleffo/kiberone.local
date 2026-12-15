<template>
    <div
        class="f fdc falis w-100 form-field-frame"
        :class="[wrapperGapClass, { 'has-error': !!error, 'is-disabled': disabled }, wrapperClass]"
    >
        <div
            v-if="label || $slots.label || $slots.headerExtra"
            class="f fjcsb faic w-100 form-field-frame__header"
        >
            <slot name="label">
                <span v-if="label" class="form-field-frame__label">{{ label }}</span>
            </slot>
            <slot name="headerExtra" />
        </div>

        <slot />

        <slot name="error">
            <span v-if="error" class="field-error form-field-frame__error">{{ error }}</span>
        </slot>
        <slot name="hint" v-if="!error || $slots.hint">
            <span v-if="hint" class="form-field-frame__hint">{{ hint }}</span>
        </slot>
    </div>
</template>

<script setup>
defineProps({
    label: {
        type: String,
        default: ''
    },
    error: {
        type: String,
        default: ''
    },
    hint: {
        type: String,
        default: ''
    },
    disabled: {
        type: Boolean,
        default: false
    },
    wrapperGapClass: {
        type: String,
        default: 'g6'
    },
    wrapperClass: {
        type: [String, Array, Object],
        default: ''
    }
})
</script>
