<script setup>
import { computed } from 'vue'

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
        <button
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
        </button>
    </nav>
</template>

<style scoped>
.app-tabs {
    min-width: 0;
}

:where(.app-tabs__item) {
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: var(--gap-6);
    color: var(--text-primary);
    font: inherit;
    cursor: pointer;
}

:where(.app-tabs__item:disabled) {
    cursor: not-allowed;
    opacity: 0.55;
}
</style>
