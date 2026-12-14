<script setup>
defineOptions({ inheritAttrs: false })

defineProps({
    variant: {
        type: String,
        default: 'grid'
    },
    columns: {
        type: String,
        default: ''
    }
})
</script>

<template>
    <div v-bind="$attrs" class="app-table" :class="`app-table--${variant}`"
        :style="columns ? { '--grid-columns': columns } : undefined">
        <slot />
    </div>
</template>
