<script setup>
import { computed } from 'vue'
import { useTabDrag } from './useTabDrag.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'

const props = defineProps({
    modelValue: {
        type: [String, Number, Object],
        default: null
    },
    items: {
        type: Array,
        default: () => []
    },
    variant: {
        type: String,
        default: 'default' // default, pills, underline, buttons
    },
    size: {
        type: String,
        default: 'md' // sm, md, lg
    },
    itemClass: {
        type: [String, Array, Object],
        default: ''
    },
    activeClass: {
        type: String,
        default: 'active'
    },
    disabled: {
        type: Boolean,
        default: false
    },
    ariaLabel: {
        type: String,
        default: 'Вкладки'
    }
})

const emit = defineEmits(['update:modelValue', 'change'])

const getItemValue = (item, index) => {
    if (typeof item === 'string' || typeof item === 'number') return item
    return item?.value ?? item?.id ?? item?.key ?? index
}

const getItemLabel = (item, index) => {
    if (typeof item === 'string' || typeof item === 'number') return String(item)
    return (
        item?.label ?? item?.title ?? item?.name ?? item?.text ?? String(getItemValue(item, index))
    )
}

const normalizedItems = computed(() => {
    return (props.items || [])
        .map((item, index) => {
            if (item === null || item === undefined) return null
            if (typeof item === 'string' || typeof item === 'number') {
                return {
                    value: item,
                    label: String(item),
                    raw: item,
                    index
                }
            }
            return {
                ...item,
                value: getItemValue(item, index),
                label: getItemLabel(item, index),
                raw: item,
                index
            }
        })
        .filter(Boolean)
})

const isItemActive = item => {
    return props.modelValue === item.value
}

const selectTab = (item, index) => {
    if (props.disabled || item?.disabled) return
    emit('update:modelValue', item.value)
    emit('change', { value: item.value, item: item.raw, index })
}

const activeIndex = computed(() => normalizedItems.value.findIndex(item => item.value === props.modelValue))
const { root, indicator, dragging, start, move, finish, guardClick, keydown } =
    useTabDrag(normalizedItems, activeIndex, selectTab)
</script>

<template>
    <nav
        ref="root"
        class="app-tabs f fw faic g6"
        :class="[`app-tabs--${variant}`, `app-tabs--${size}`, { 'app-tabs--dragging': dragging }]"
        role="tablist"
        :aria-label="ariaLabel"
        @pointerdown="start"
        @pointermove="move"
        @pointerup="finish"
        @pointercancel="finish"
        @lostpointercapture="finish"
        @click.capture="guardClick"
        @keydown="keydown"
    >
        <span
            v-if="indicator"
            class="app-tabs__indicator"
            :style="indicator"
            aria-hidden="true"
        />
        <AppButton
            v-for="(item, index) in normalizedItems"
            :key="item.value ?? index"
            type="button"
            role="tab"
            class="app-tabs__item tab-link f faic fjcc g6"
            :class="[
                itemClass,
                item.class,
                {
                    'app-tabs__item--active': isItemActive(item),
                    [activeClass]: isItemActive(item),
                    'app-tabs__item--disabled': item.disabled || disabled,
                    disabled: item.disabled || disabled
                }
            ]"
            :aria-selected="isItemActive(item)"
            :aria-label="item.ariaLabel"
            :hint-u="item.hint ?? item.ariaLabel"
            :disabled="item.disabled || disabled"
            @click="selectTab(item, index)"
        >
            <slot
                name="item"
                :item="item"
                :active="isItemActive(item)"
                :index="index"
                :select="() => selectTab(item, index)"
            >
                <slot name="icon" :item="item" :active="isItemActive(item)">
                    <AppIcon
                        v-if="item.icon"
                        :name="item.icon"
                        class="app-tabs__icon"
                        aria-hidden="true"
                    />
                </slot>
                <span class="app-tabs__label">
                    <slot name="label" :item="item" :active="isItemActive(item)">
                        {{ item.label }}
                    </slot>
                </span>
                <slot name="badge" :item="item" :active="isItemActive(item)">
                    <AppBadge
                        v-if="item.badge !== undefined && item.badge !== null"
                        size="sm"
                        class="app-tabs__badge"
                    >
                        {{ item.badge }}
                    </AppBadge>
                </slot>
            </slot>
        </AppButton>
    </nav>
</template>

<style scoped>
.app-tabs {
    position: relative;
    isolation: isolate;
    touch-action: pan-y pinch-zoom;
    user-select: none;
    flex: 1 1 0%;
    width: 100%;
    min-width: 0;
}

:where(.app-tabs__item) {
    min-width: 0;
    color: var(--interactive-color);
    font: inherit;
    cursor: pointer;
}

:where(.app-tabs__item:disabled) {
    cursor: not-allowed;
    opacity: 0.55;
}

.app-tabs__item {
    flex: 1 1 0%;
    min-height: 40px;
    padding: 0 var(--padding-16);
    border: none;
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    color: var(--interactive-color);
    font-family: var(--kiberone-font-family);
    font-size: var(--font-size-12);
    font-weight: 700;
    line-height: 1.15;
    letter-spacing: 0;
    text-transform: uppercase;
    white-space: nowrap;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard);
}

.app-tabs__item > :deep(*) {
    position: relative;
    z-index: 1;
}

.app-tabs__item--active,
.app-tabs__item.active {
    background-color: var(--transparent);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
    color: var(--white);
}

@media (hover: hover) and (pointer: fine) {
    .app-tabs__item:not(:disabled, .is-disabled, .app-tabs__item--active):hover,
    .app-tabs--pills .app-tabs__item:not(:disabled, .is-disabled, .app-tabs__item--active):hover {
        background-color: color-mix(in srgb, var(--text-primary) 7%, var(--surface-primary));
    }
}

.app-tabs__icon {
    width: 18px;
    height: 18px;
    flex: 0 0 18px;
}

.app-tabs__label {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
}

.app-tabs__badge {
    flex: 0 0 auto;
}

.app-tabs--sm .app-tabs__item {
    min-height: 34px;
    padding: 0 var(--padding-12);
    font-size: var(--font-size-11);
}

.app-tabs--lg .app-tabs__item {
    min-height: 46px;
    padding: 0 var(--padding-16);
    font-size: var(--font-size-13);
}

.app-tabs--pills {
    display: inline-flex;
    flex-wrap: nowrap;
    gap: 0;
    padding: var(--padding-3);
    border-radius: var(--ui-pill-radius);
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.app-tabs--pills .app-tabs__item {
    min-height: 34px;
    position: relative;
    padding: 0 var(--padding-16);
    border-radius: var(--ui-pill-radius);
    background-color: var(--transparent);
    box-shadow: none;
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0;
}

.app-tabs--pills .app-tabs__item--active,
.app-tabs--pills .app-tabs__item.active {
    color: var(--text-on-accent);
    box-shadow: none;
}

.app-tabs__indicator {
    position: absolute;
    top: 0;
    left: 0;
    z-index: 1;
    border-radius: var(--ui-radius);
    background-color: var(--interactive-color);
    pointer-events: none;
    transition:
        transform var(--motion-duration-standard) var(--motion-ease-out),
        width var(--motion-duration-standard) var(--motion-ease-out),
        height var(--motion-duration-standard) var(--motion-ease-out);
}

.app-tabs--pills .app-tabs__indicator {
    border-radius: var(--ui-pill-radius);
    background-color: var(--accent-color);
}

.app-tabs--dragging .app-tabs__indicator {
    transition-duration: calc(var(--motion-duration-quick) / 3);
}

.app-tabs--dragging .app-tabs__item {
    cursor: grabbing;
    transition-duration: var(--motion-duration-quick);
}

.app-tabs--pills .app-tabs__badge {
    background-color: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: none;
}

.app-tabs--pills.app-tabs--sm .app-tabs__item {
    min-height: 28px;
    padding: 0 var(--padding-12);
    font-size: var(--font-size-12);
}
</style>
