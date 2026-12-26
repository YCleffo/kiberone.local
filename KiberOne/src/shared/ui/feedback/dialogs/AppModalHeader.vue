<script setup>
defineProps({
    title: {
        type: String,
        default: ''
    },
    subtitle: {
        type: String,
        default: ''
    },
    showClose: {
        type: Boolean,
        default: true
    },
    closeAriaLabel: {
        type: String,
        default: 'Закрыть окно'
    },
    closeIconColor: { type: String, default: 'var(--interactive-color)' },
    closeHint: { type: String, default: undefined },
    sticky: {
        type: Boolean,
        default: true
    },
    tag: {
        type: String,
        default: 'div'
    },
    titleTag: {
        type: String,
        default: 'h3'
    },
    titleId: {
        type: String,
        default: null
    },
    headerClass: {
        type: [String, Array, Object],
        default: ''
    }
})

const emit = defineEmits(['close'])
</script>

<template>
    <component
        :is="tag"
        class="app-modal-header modal__header f fjcsb faic w-100 u__s"
        :class="[sticky ? 'sticky-header' : '', headerClass]"
    >
        <div class="f faic g12 app-modal-header__main min-w-0">
            <slot name="prefix" />

            <div class="f fdc g4 app-modal-header__titles min-w-0">
                <slot name="title">
                    <component
                        :is="titleTag"
                        :id="titleId"
                        class="app-modal-header__title text-truncate m-0"
                        :title="title"
                    >
                        {{ title }}
                    </component>
                </slot>

                <slot name="subtitle">
                    <p v-if="subtitle" class="app-modal-header__subtitle text-truncate m-0">
                        {{ subtitle }}
                    </p>
                </slot>
            </div>
        </div>

        <div class="f faic g12 app-modal-header__actions flex-shrink-0">
            <slot name="actions" />

            <slot name="close">
                <AppButton
                    v-if="showClose"
                    type="button"
                    class="close__btn f faic fjcc"
                    :aria-label="closeAriaLabel"
                    :hint-u="closeHint"
                    @click="emit('close', $event)"
                >
                    <AppIcon
                        name="close-frame"
                        :size="36"
                        :color="closeIconColor"
                        viewBox="0 0 36 36"
                    />
                    <AppIcon
                        name="close-cross"
                        :size="18"
                        :color="closeIconColor"
                        class="close__btn__cross"
                    />
                </AppButton>
            </slot>
        </div>
    </component>
</template>

<style scoped>
.app-modal-header {
    color: var(--interactive-color);
    text-align: left;
    width: 100%;
    padding: var(--padding-24);
    background-color: var(--surface-primary);
    box-sizing: border-box;
}

.app-modal-header.sticky-header {
    position: sticky;
    top: 0;
    z-index: var(--z-content-raised);
}

.app-modal-header :deep(.close__btn:focus-visible) {
    outline: none;
    background-color: var(--surface-selected);
}

.app-modal-header__title {
    font-size: clamp(var(--font-size-14), 3.5cqw, var(--font-size-18));
    font-weight: 700;
    color: var(--interactive-color);
    line-height: 1.3;
}

.app-modal-header__subtitle {
    font-size: var(--font-size-13);
    color: var(--interactive-color);
    opacity: 0.75;
    line-height: 1.3;
}

@container page (max-width: 540px) {
    .app-modal-header {
        padding: var(--padding-12);
    }
}
</style>
