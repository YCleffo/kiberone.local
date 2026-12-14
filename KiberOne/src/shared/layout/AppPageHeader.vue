<script setup>
import ClockDate from '@/shared/ui/system/ClockDate.vue'

defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    showClock: { type: Boolean, default: true }
})
</script>

<template>
    <header class="page__title app-page-header f fjcsb g24 faic scroll">
        <div class="pc__title app-page-header__title f fdc g6 min-w-0">
            <slot name="title">
                <h1 class="app-page-header__heading">{{ title }}</h1>
            </slot>
            <slot name="subtitle">
                <span v-if="subtitle" class="app-page-header__subtitle">{{ subtitle }}</span>
            </slot>
        </div>

        <div v-if="$slots.actions" class="app-page-header__actions f faic g12">
            <slot name="actions" />
        </div>

        <div class="app-page-header__right f faic g12">
            <slot name="right">
                <ClockDate v-if="showClock" />
            </slot>
        </div>
    </header>
</template>
<style scoped>
.app-page-header {
    width: 100%;
    height: auto;
    min-height: 60px;
    flex-shrink: 0;
    flex-wrap: wrap;
    gap: var(--gap-6) clamp(8px, 1.5vw, 24px);
    overflow: visible;
}

.app-page-header__title {
    min-width: 0;
    flex: 1 1 auto;
}

.app-page-header__heading {
    margin: 0;
    font-size: 20px;
    font-weight: 500;
    line-height: 1.2;
    color: var(--text-primary);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.app-page-header__subtitle {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: var(--blue__white-mutted-7);
    font-size: 13px;
    font-weight: 400;
}

.app-page-header__actions {
    flex-shrink: 0;
}

.app-page-header__right {
    flex-shrink: 0;
    max-width: 100%;
    margin-inline-start: auto;
}
</style>
