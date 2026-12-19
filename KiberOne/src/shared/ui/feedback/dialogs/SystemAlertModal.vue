<template>
    <div
        class="modal__system-backdrop"
        :class="backdropClass"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        :aria-describedby="messageId"
        @pointerdown.stop="handleBackdropPointerDown"
        @mousedown.stop
        @mouseup.stop
        @click.stop="handleBackdropClick"
    >
        <div ref="dialogRef" class="modal__error__content f fdc g24 u__s" tabindex="-1" @click.stop>
            <h3 :id="titleId">
                <slot name="title">{{ title }}</slot>
            </h3>
            <p :id="messageId">
                <slot name="message">{{ message }}</slot>
            </p>

            <slot name="actions">
                <div v-if="showConfirm || showCancel" class="f g12">
                    <AppButton
                        v-if="showCancel"
                        variant="danger"
                        size="lg"
                        block
                        @click="emit('cancel')"
                    >
                        {{ cancelText }}
                    </AppButton>
                    <AppButton
                        v-if="showConfirm"
                        variant="primary"
                        size="lg"
                        block
                        @click="emit('confirm')"
                    >
                        {{ confirmText }}
                    </AppButton>
                </div>
                <AppButton
                    v-else-if="showClose"
                    variant="danger"
                    size="lg"
                    block
                    @click="emit('close')"
                >
                    {{ closeText }}
                </AppButton>
            </slot>
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue'
import { useFocusTrap } from '@/shared/lib/composables/useFocusTrap.js'

const props = defineProps({
    title: {
        type: String,
        default: ''
    },
    message: {
        type: String,
        default: ''
    },
    titleId: {
        type: String,
        default: 'alert-dialog-title'
    },
    messageId: {
        type: String,
        default: 'alert-dialog-message'
    },
    backdropClass: {
        type: String,
        default: ''
    },
    confirmText: {
        type: String,
        default: 'Да'
    },
    cancelText: {
        type: String,
        default: 'Нет'
    },
    closeText: {
        type: String,
        default: 'Закрыть'
    },
    showConfirm: {
        type: Boolean,
        default: false
    },
    showCancel: {
        type: Boolean,
        default: false
    },
    showClose: {
        type: Boolean,
        default: false
    },
    closeOnBackdrop: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['confirm', 'cancel', 'close'])
const pointerStartedOnBackdrop = ref(false)
const dialogRef = ref(null)

useFocusTrap(dialogRef, true)

const handleBackdropPointerDown = (event) => {
    pointerStartedOnBackdrop.value = event.target === event.currentTarget
}

const handleBackdropClick = (event) => {
    const shouldClose =
        props.closeOnBackdrop &&
        pointerStartedOnBackdrop.value &&
        event.target === event.currentTarget
    pointerStartedOnBackdrop.value = false

    if (shouldClose) {
        emit('close', event)
    }
}
</script>
<style scoped>
.modal__system-backdrop {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: var(--overlay-backdrop);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 2147482200;
    backdrop-filter: blur(var(--blur-small));
    -webkit-backdrop-filter: blur(var(--blur-small));
}

.modal__system-backdrop.modal__error {
    z-index: 2147482200;
}

.modal__error__content {
    width: min(520px, 100%);
    max-height: 100%;
    overflow: auto;
    background: var(--surface-primary) !important;
    color: var(--interactive-color) !important;
    padding: var(--padding-24);
    border-radius: var(--ui-radius);
    text-align: center;
    box-shadow: var(--shadow-elevation-large);
    box-sizing: border-box;
}

.modal__error__content h3 {
    font-size: var(--font-size-20);
    text-transform: uppercase;
    color: var(--interactive-color) !important;
    margin: 0;
    font-weight: 700;
}

.modal__error__content p {
    font-size: var(--font-size-18);
    color: var(--interactive-color) !important;
    margin: 0;
    overflow-wrap: anywhere;
    line-height: 1.4;
}

.modal__error__content .btn {
    border-radius: var(--ui-radius);
    font-size: var(--font-size-18);
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.02em;
    cursor: pointer;
    outline: none;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: var(--padding-24);
}
</style>
