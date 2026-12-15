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
        <template v-if="name === 'edit'">
            <use href="#icon-edit-base" class="edit-base" />
            <use href="#icon-edit-pen" class="edit-pen" />
        </template>

        <template v-else-if="name === 'search'">
            <g transform="translate(12 12) scale(1.12) translate(-12 -12)">
                <use href="#icon-search-base" />

                <g class="search-dot">
                    <use href="#icon-search-dot" />
                </g>
            </g>
        </template>

        <template v-else-if="name === 'logout'">
            <g transform="translate(12 12.5) scale(1.12) translate(-12 -12.5)">
                <g class="logout-disc">
                    <use href="#icon-logout-disc" />
                </g>

                <g class="logout-arrow">
                    <use href="#icon-logout-arrow" />
                </g>
            </g>
        </template>

        <template v-else>
            <use :href="`#icon-${name}`" />
        </template>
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
