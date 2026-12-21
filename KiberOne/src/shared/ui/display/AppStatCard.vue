<template>
    <component
        :is="tag"
        class="admin-summary-card f fdc fjcsb u__s"
        :class="[cardClass, { 'is-active': isActive, pointer: clickable }]"
        @click="handleClick"
    >
        <span class="admin-summary-card__label" :class="labelClass">
            <slot name="label">{{ label }}</slot>
        </span>
        <strong class="admin-summary-card__value" :class="valueClass">
            <slot name="value-prefix" />
            <slot name="value">{{ value }}</slot>
            <slot name="value-suffix" />
        </strong>
        <small v-if="hint || note" class="admin-summary-card__note" :class="noteClass">
            <slot name="hint">{{ hint || note }}</slot>
        </small>
    </component>
</template>

<script setup>
defineProps({
    label: {
        type: String,
        default: ''
    },
    value: {
        type: [String, Number],
        default: ''
    },
    hint: {
        type: String,
        default: ''
    },
    note: {
        type: String,
        default: ''
    },
    tag: {
        type: String,
        default: 'div'
    },
    isActive: {
        type: Boolean,
        default: false
    },
    clickable: {
        type: Boolean,
        default: false
    },
    cardClass: {
        type: [String, Array, Object],
        default: ''
    },
    labelClass: {
        type: [String, Array, Object],
        default: ''
    },
    valueClass: {
        type: [String, Array, Object],
        default: ''
    },
    noteClass: {
        type: [String, Array, Object],
        default: ''
    }
})

const emit = defineEmits(['click'])

const handleClick = (event) => {
    emit('click', event)
}
</script>

<style scoped>
.admin-summary-card {
    min-height: 92px;
    padding: var(--padding-12) var(--padding-24);
    border-radius: var(--ui-radius);
    background-color: var(--surface-control);
    color: var(--text-primary);
    overflow: hidden;
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.admin-summary-card span,
.admin-summary-card small {
    font-size: var(--font-size-13);
    opacity: 0.82;
}

.admin-summary-card strong {
    font-size: 34px;
    line-height: 1;
}

@media (max-width: 768px) {
    .admin-summary-card {
        min-height: 72px;
        padding: var(--padding-10) var(--padding-12);
        gap: var(--gap-4);
        border-radius: var(--ui-radius);
    }

    .admin-summary-card span,
    .admin-summary-card small {
        font-size: var(--font-size-11);
        line-height: 1.2;
        opacity: 0.88;
    }

    .admin-summary-card strong {
        font-size: var(--font-size-24);
    }
}
</style>
