<script setup>
defineProps({
    size: {
        type: [String, Number],
        default: undefined
    }
})
</script>

<template>
    <span
        class="app-spinner skeleton-spinner"
        :style="size ? { width: `${size}px`, height: `${size}px` } : undefined"
    />
</template>

<style scoped></style>
