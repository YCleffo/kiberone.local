<script setup>
import { computed, useSlots } from 'vue'

const props = defineProps({
    as: {
        type: String,
        default: 'div'
    },
    variant: {
        type: String,
        default: 'panel',
        validator: (val) => ['panel', 'card', 'outline', 'flat'].includes(val)
    },
    padding: {
        type: String,
        default: 'md',
        validator: (val) => ['none', 'sm', 'md', 'lg'].includes(val)
    },
    radius: {
        type: String,
        default: 'lg',
        validator: (val) => ['none', 'sm', 'md', 'lg'].includes(val)
    },
    title: {
        type: String,
        default: ''
    },
    subtitle: {
        type: String,
        default: ''
    },
    loading: {
        type: Boolean,
        default: false
    },
    loadingText: {
        type: String,
        default: 'Загрузка...'
    },
    empty: {
        type: Boolean,
        default: false
    },
    emptyIcon: {
        type: String,
        default: 'search'
    },
    emptyTitle: {
        type: String,
        default: 'Нет данных'
    },
    emptyDescription: {
        type: String,
        default: ''
    },
    scrollable: {
        type: Boolean,
        default: false
    },
    shadow: {
        type: Boolean,
        default: true
    },
    headerClass: {
        type: [String, Array, Object],
        default: ''
    },
    bodyClass: {
        type: [String, Array, Object],
        default: ''
    },
    footerClass: {
        type: [String, Array, Object],
        default: ''
    }
})

const slots = useSlots()

const hasHeader = computed(() => {
    return Boolean(slots.header || slots.title || slots.actions || props.title || props.subtitle)
})

const hasFooter = computed(() => {
    return Boolean(slots.footer)
})

const cardClasses = computed(() => [
    'app-card',
    `app-card--${props.variant}`,
    `app-card--pad-${props.padding}`,
    `app-card--radius-${props.radius}`,
    {
        'app-card--shadow': props.shadow,
        'app-card--scrollable': props.scrollable,
        'app-card--loading': props.loading,
        'app-card--empty': props.empty
    }
])
</script>

<template>
    <component :is="as" :class="cardClasses">
        <header v-if="hasHeader" class="app-card__header" :class="headerClass">
            <slot name="header">
                <div class="app-card__header-main">
                    <slot name="title">
                        <h3 v-if="title" class="app-card__title">{{ title }}</h3>
                    </slot>
                    <p v-if="subtitle" class="app-card__subtitle">{{ subtitle }}</p>
                </div>
                <div v-if="slots.actions" class="app-card__actions">
                    <slot name="actions" />
                </div>
            </slot>
        </header>

        <div class="f fdc f1 w-100 h-100 scrollbar" :class="bodyClass">
            <template v-if="loading">
                <slot name="loading">
                    <div class="app-card__loading-wrap">
                        <AppLoading :text="loadingText" />
                    </div>
                </slot>
            </template>

            <template v-else-if="empty">
                <slot name="empty">
                    <AppEmptyState
                        :icon="emptyIcon"
                        :title="emptyTitle"
                        :description="emptyDescription"
                        class="app-card__empty-state"
                    >
                        <slot name="empty-actions" />
                    </AppEmptyState>
                </slot>
            </template>

            <template v-else>
                <slot />
            </template>
        </div>

        <footer v-if="hasFooter" class="app-card__footer" :class="footerClass">
            <slot name="footer" />
        </footer>
    </component>
</template>

<style scoped></style>
