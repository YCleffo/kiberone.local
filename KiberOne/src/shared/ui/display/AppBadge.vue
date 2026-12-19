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
.app-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: var(--gap-4);
    max-width: 100%;
    padding: var(--padding-2) var(--padding-8);
    border-radius: var(--ui-pill-radius);
    background-color: var(--main-color-mutted-1);
    color: var(--interactive-color);
    font-family: var(--kiberone-font-family);
    font-size: var(--font-size-11);
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
}

.app-badge__content {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
}

.app-badge--sm {
    padding: var(--padding-2) var(--padding-6);
    font-size: var(--font-size-10);
}

.app-badge--lg {
    padding: var(--padding-4) var(--padding-10);
    font-size: var(--font-size-12);
}

.app-badge--primary {
    background-color: var(--accent-color);
    color: var(--text-on-interactive);
}

.app-badge--secondary {
    background-color: var(--main-color-mutted-1);
    color: var(--interactive-color);
}

.app-badge--success {
    background-color: var(--status-success-soft);
    color: var(--status-success-text);
}

.app-badge--danger {
    background-color: var(--status-danger-soft-12);
    color: var(--status-danger-text);
}

.app-badge--warning {
    background-color: var(--status-warning-soft);
    color: var(--status-warning-text);
}

.app-badge--info {
    background-color: var(--main-color-mutted-1);
    color: var(--interactive-color);
}

.app-badge--muted {
    background-color: var(--surface-raised);
    color: var(--text-secondary);
}

.app-badge--outline {
    background-color: var(--transparent);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-3);
}

.app-badge__dot {
    width: 6px;
    height: 6px;
    flex: 0 0 6px;
    border-radius: 100%;
    background-color: currentColor;
}

.app-badge__icon {
    width: 12px;
    height: 12px;
    flex: 0 0 12px;
}
</style>
