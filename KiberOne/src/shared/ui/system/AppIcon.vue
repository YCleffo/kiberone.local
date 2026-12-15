<template>
    <svg
        :class="['icon', `icon-${name}`]"
        :width="size"
        :height="size"
        :viewBox="viewBox"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
        overflow="visible"
        :style="{ color: color }"
    >
        <use :href="`#icon-${name}`" />
    </svg>
</template>

<script setup>
defineProps({
    name: {
        type: String,
        required: true
    },
    size: {
        type: [String, Number],
        default: 24
    },
    color: {
        type: String,
        default: 'currentColor'
    },
    strokeWidth: {
        type: [String, Number],
        default: 1.5
    },
    viewBox: {
        type: String,
        default: '0 0 24 24'
    }
})
</script>
<style scoped>
.icon {
    display: inline-block;
    vertical-align: middle;
    flex-shrink: 0;
    stroke-width: v-bind(strokeWidth);
    overflow: visible;
}

.icon.rotated-right {
    transform: rotate(-90deg);
}
</style>
