<script setup>
import AppSpinner from '@/shared/ui/feedback/status/AppSpinner.vue'

defineProps({
    text: {
        type: String,
        default: ''
    },
    spinnerClass: {
        type: [String, Array, Object],
        default: ''
    },
    size: {
        type: [String, Number],
        default: undefined
    }
})
</script>

<template>
    <div class="app-loading f faic fjcc g12" role="status" aria-live="polite" aria-busy="true">
        <slot name="spinner">
            <AppSpinner :class="spinnerClass" :size="size" />
        </slot>
        <span v-if="text || $slots.default || $slots.text" class="app-loading-text">
            <slot name="text">
                <slot>{{ text }}</slot>
            </slot>
        </span>
    </div>
</template>

<style scoped></style>
