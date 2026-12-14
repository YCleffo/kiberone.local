<script setup>
defineProps({
    variant: {
        type: String,
        default: 'default' // primary, secondary, success, danger, warning, info, muted, outline
    },
    size: {
        type: String,
        default: 'md' // sm, md, lg
    },
    pill: {
        type: Boolean,
        default: false
    },
    dot: {
        type: Boolean,
        default: false
    },
    dotColor: {
        type: String,
        default: ''
    },
    icon: {
        type: String,
        default: null
    },
    iconSize: {
        type: [Number, String],
        default: 14
    }
})
</script>

<template>
    <span
        class="app-badge"
        :class="[
            `app-badge--${variant}`,
            `app-badge--${size}`,
            {
                'app-badge--pill': pill,
                'app-badge--dot': dot
            }
        ]"
    >
        <slot name="dot">
            <span
                v-if="dot"
                class="app-badge__dot online-indicator-dot"
                :style="dotColor ? { backgroundColor: dotColor } : undefined"
                aria-hidden="true"
            />
        </slot>
        <slot name="icon">
            <AppIcon
                v-if="icon"
                :name="icon"
                :size="iconSize"
                class="app-badge__icon"
                aria-hidden="true"
            />
        </slot>
        <span v-if="$slots.default" class="app-badge__content">
            <slot />
        </span>
    </span>
</template>

<style scoped>

</style>
