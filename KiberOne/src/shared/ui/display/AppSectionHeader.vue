<script setup>
defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    titleId: { type: String, default: undefined },
    titleTag: { type: String, default: 'h3' },
    size: { type: String, default: 'md' },
    stacked: Boolean
})
</script>
<template>
    <header
        class="app-section-header f g12"
        :class="[stacked ? 'fdc' : 'faic fjcsb fwrap', `app-section-header--${size}`]"
    >
        <div
            v-if="title || subtitle || $slots.heading"
            class="app-section-header__heading f fdc g6 min-w-0"
        >
            <slot name="heading">
                <component
                    :is="titleTag"
                    v-if="title"
                    :id="titleId"
                    class="app-section-header__title"
                    >{{ title }}</component
                >
                <p v-if="subtitle" class="app-section-header__subtitle">{{ subtitle }}</p>
            </slot>
        </div>
        <slot name="actions" />
    </header>
</template>
<style scoped>
.app-section-header {
    width: 100%;
}
.app-section-header__title {
    margin: 0;
    color: var(--text-primary);
    font-size: var(--font-size-16);
    font-weight: 700;
}
.app-section-header__subtitle {
    margin: 0;
    color: var(--text-secondary);
    font-size: var(--font-size-12);
    line-height: 1.4;
}
.app-section-header--sm .app-section-header__title {
    font-size: var(--font-size-13);
}
.app-section-header--lg .app-section-header__title {
    font-size: var(--font-size-20);
}
.app-section-header--xl .app-section-header__title {
    font-size: var(--font-size-24);
}
.app-section-header--xl .app-section-header__subtitle {
    font-size: var(--font-size-14);
}
</style>
