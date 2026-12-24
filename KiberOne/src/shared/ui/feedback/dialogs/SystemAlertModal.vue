<template>
    <AppDialogSurface
        class="modal__system-backdrop"
        :class="backdropClass"
        card-class="modal__error__content u__s"
        variant="alert"
        width="440px"
        :title-id="titleId"
        :message-id="messageId"
        :close-on-backdrop="closeOnBackdrop"
        @backdrop="emit('close', $event)"
        :close-on-esc="showClose"
        @escape="emit('close', $event)"
    >
        <h3 :id="titleId" class="app-dialog-title">
            <slot name="title">{{ title }}</slot>
        </h3>
        <p :id="messageId" class="app-dialog-message">
            <slot name="message">{{ message }}</slot>
        </p>

        <template #footer>
            <slot name="actions">
                <div v-if="showConfirm || showCancel" class="app-dialog-actions">
                    <AppButton
                        v-if="showCancel"
                        variant="danger"
                        size="md"
                        class="w-100"
                        block
                        @click="emit('cancel')"
                    >
                        {{ cancelText }}
                    </AppButton>
                    <AppButton
                        v-if="showConfirm"
                        variant="primary"
                        size="md"
                        class="w-100"
                        block
                        @click="emit('confirm')"
                    >
                        {{ confirmText }}
                    </AppButton>
                </div>
                <AppButton
                    v-else-if="showClose"
                    variant="danger"
                    size="md"
                    class="w-100"
                    block
                    @click="emit('close')"
                >
                    {{ closeText }}
                </AppButton>
            </slot>
        </template>
    </AppDialogSurface>
</template>

<script setup>
import AppDialogSurface from '@/shared/ui/feedback/dialogs/AppDialogSurface.vue'

defineProps({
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
</script>
