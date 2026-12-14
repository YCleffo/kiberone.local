<script setup>
defineOptions({ inheritAttrs: false })

defineProps({
    modelValue: { type: String, default: '' },
    inputId: { type: String, required: true },
    placeholder: { type: String, default: 'Поиск...' },
    ariaLabel: { type: String, default: 'Поиск' }
})

defineEmits(['update:modelValue'])
</script>

<template>
    <div v-bind="$attrs" class="staff-directory-toolbar f g12 fjcsb faic w-100">
        <AppSearchBar
            :id="inputId"
            :model-value="modelValue"
            :placeholder="placeholder"
            :aria-label="ariaLabel"
            @update:model-value="$emit('update:modelValue', $event)"
        />
        <div v-if="$slots.actions" class="staff-directory-toolbar__actions f g6 w-100">
            <slot name="actions" />
        </div>
        <slot />
    </div>
</template>
