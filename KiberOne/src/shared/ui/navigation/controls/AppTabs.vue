<script setup>
import { computed } from 'vue'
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

const isItemActive = (item, index) => {
    const val = item?.value ?? getItemValue(item, index)
    return props.modelValue === val
}

const selectTab = (item, index) => {
    if (props.disabled || item?.disabled) return
    const val = item?.value ?? getItemValue(item, index)
    emit('update:modelValue', val)
    emit('change', { value: val, item: item?.raw ?? item, index })
}
</script>

<template>
    <nav
        class="app-tabs"
        :class="[`app-tabs--${variant}`, `app-tabs--${size}`]"
        role="tablist"
        :aria-label="ariaLabel"
    >
        <AppButton
            v-for="(item, index) in normalizedItems"
            :key="item.value ?? index"
            type="button"
            role="tab"
            class="app-tabs__item tab-link"
            :class="[
                itemClass,
                {
                    'app-tabs__item--active': isItemActive(item, index),
                    [activeClass]: isItemActive(item, index),
                    'app-tabs__item--disabled': item.disabled || disabled,
                    disabled: item.disabled || disabled
                }
            ]"
            :aria-selected="isItemActive(item, index)"
            :disabled="item.disabled || disabled"
            @click="selectTab(item, index)"
        >
            <slot
                name="item"
                :item="item"
                :active="isItemActive(item, index)"
                :index="index"
                :select="() => selectTab(item, index)"
            >
                <slot name="icon" :item="item" :active="isItemActive(item, index)">
                    <AppIcon
                        v-if="item.icon"
                        :name="item.icon"
                        class="app-tabs__icon"
                        aria-hidden="true"
                    />
                </slot>
                <span class="app-tabs__label">
                    <slot name="label" :item="item" :active="isItemActive(item, index)">
                        {{ item.label }}
                    </slot>
                </span>
                <slot name="badge" :item="item" :active="isItemActive(item, index)">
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
    display: flex;
    flex: 1 1 0%;
    width: 100%;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--gap-6);
    min-width: 0;
}

:where(.app-tabs__item) {
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: var(--gap-6);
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
    padding: 0 var(--padding-14);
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

.app-tabs__item--active,
.app-tabs__item.active {
    background-color: var(--interactive-color);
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
    padding: 0 var(--padding-10);
    font-size: var(--font-size-11);
}

.app-tabs--lg .app-tabs__item {
    min-height: 46px;
    padding: 0 var(--padding-18);
    font-size: var(--font-size-13);
}

.app-tabs--pills {
    display: inline-flex;
    flex-wrap: nowrap;
    gap: 0;
    padding: var(--padding-3);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.app-tabs--pills .app-tabs__item {
    min-height: 34px;
    padding: 0 var(--padding-14);
    border-radius: var(--ui-radius);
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
    background-color: var(--accent-color);
    color: var(--text-on-accent);
    box-shadow: none;
}

.app-tabs--pills .app-tabs__badge {
    background-color: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: none;
}

.app-tabs--pills.app-tabs--sm .app-tabs__item {
    min-height: 28px;
    padding: 0 var(--padding-10);
    font-size: var(--font-size-12);
}
</style>
