<script setup>
defineProps({ visible: { type: Boolean, required: true } })
</script>

<template>
    <div v-if="visible" class="app-tooltip-positioner">
        <slot />
    </div>
</template>
