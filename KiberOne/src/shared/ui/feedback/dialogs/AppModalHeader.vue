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
        :class="[
            sticky ? 'sticky-header' : '',
            headerClass
        ]"
    >
        <div class="f faic g12 app-modal-header__main min-w-0">
            <slot name="prefix" />

            <div class="f fdc g4 app-modal-header__titles min-w-0">
                <slot name="title">
                    <component
                        :is="titleTag"
                        :id="titleId"
                        class="app-modal-header__title text-truncate m-0"
                    >
                        {{ title }}
                    </component>
                </slot>

                <slot name="subtitle">
                    <p
                        v-if="subtitle"
                        class="app-modal-header__subtitle text-truncate m-0"
                    >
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
                    @click="emit('close', $event)"
                >
                    <AppIcon
                        name="close-frame"
                        :size="36"
                        color="var(--blue__white)"
                        viewBox="0 0 36 36"
                    />
                    <AppIcon
                        name="close-cross"
                        :size="18"
                        color="var(--blue__white)"
                        class="close__btn__cross"
                        viewBox="0 0 36 36"
                    />
                </AppButton>
            </slot>
        </div>
    </component>
</template>

