<script setup>
import { getDialogPortalTarget } from '@/shared/lib/composables/useDialogLayer.js'
import { computed, ref, useId } from 'vue'
import AppDialogSurface from '@/shared/ui/feedback/dialogs/AppDialogSurface.vue'

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false
    },
    title: {
        type: String,
        default: 'Подтверждение'
    },
    message: {
        type: String,
        default: ''
    },
    description: {
        type: String,
        default: ''
    },
    variant: {
        type: String,
        default: 'info',
        validator: (val) => ['danger', 'warning', 'primary', 'info', 'success'].includes(val)
    },
    confirmText: {
        type: String,
        default: null
    },
    cancelText: {
        type: String,
        default: 'Отмена'
    },
    confirmVariant: {
        type: String,
        default: null
    },
    cancelVariant: {
        type: String,
        default: 'secondary'
    },
    loading: {
        type: Boolean,
        default: false
    },
    onConfirm: {
        type: Function,
        default: null
    },
    icon: {
        type: String,
        default: null
    },
    showIcon: {
        type: Boolean,
        default: true
    },
    teleportTo: {
        type: String,
        default: 'body'
    },
    closeOnBackdrop: {
        type: Boolean,
        default: true
    },
    closeOnEsc: {
        type: Boolean,
        default: true
    },
    autoClose: {
        type: Boolean,
        default: true
    },
    width: {
        type: String,
        default: '440px'
    },
    queueCount: {
        type: Number,
        default: 0
    }
})

const emit = defineEmits(['update:modelValue', 'confirm', 'cancel', 'close'])

const internalLoading = ref(false)
const confirmBtnRef = ref(null)

const isBusy = computed(() => props.loading || internalLoading.value)
const displayMessage = computed(() => props.message || props.description)

const resolvedConfirmText = computed(() => {
    if (props.confirmText) return props.confirmText
    return props.variant === 'danger' ? 'Удалить' : 'Подтвердить'
})

const resolvedConfirmVariant = computed(() => {
    if (props.confirmVariant) return props.confirmVariant
    if (props.variant === 'danger') return 'danger'
    if (props.variant === 'warning') return 'primary'
    if (props.variant === 'success') return 'primary'
    return 'primary'
})

const dialogId = useId()
const titleId = `confirm-title-${dialogId}`
const messageId = `confirm-desc-${dialogId}`

const close = (confirmed = false) => {
    emit('update:modelValue', false)
    emit('close', confirmed)
}

const handleConfirm = async (event) => {
    if (isBusy.value) return

    if (typeof props.onConfirm === 'function') {
        try {
            internalLoading.value = true
            const result = await props.onConfirm(event)
            if (result !== false) {
                close(true)
            }
        } catch (err) {
            console.error('AppConfirmDialog onConfirm error:', err)
        } finally {
            internalLoading.value = false
        }
        return
    }

    emit('confirm', event)
    if (props.autoClose && !props.loading) {
        close(true)
    }
}

const handleCancel = (event) => {
    if (isBusy.value) return
    emit('cancel', event)
    close(false)
}
</script>

<template>
    <Teleport
        :to="teleportTo === 'body' ? getDialogPortalTarget() : teleportTo"
        :disabled="!teleportTo"
    >
        <Transition name="k-modal">
            <AppDialogSurface
                v-if="modelValue"
                class="app-confirm-dialog__backdrop"
                :card-class="['app-confirm-dialog__card', `app-confirm-dialog__card--${variant}`]"
                :title-id="titleId"
                :message-id="displayMessage ? messageId : undefined"
                :width="width"
                :close-on-backdrop="closeOnBackdrop && !isBusy"
                @backdrop="handleCancel"
                :close-on-esc="closeOnEsc && !isBusy"
                @escape="handleCancel"
            >
                <div
                    v-if="showIcon"
                    class="app-confirm-dialog__icon-wrap"
                    :class="`app-confirm-dialog__icon-wrap--${variant}`"
                >
                    <slot name="icon">
                        <AppIcon v-if="icon" :name="icon" size="28" />
                        <AppIcon v-else-if="variant === 'danger'" name="trash" size="26" />
                        <svg
                            v-else-if="variant === 'warning'"
                            class="app-confirm-dialog__svg-icon"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path
                                d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"
                            />
                            <line x1="12" y1="9" x2="12" y2="13" />
                            <line x1="12" y1="17" x2="12.01" y2="17" />
                        </svg>
                        <AppIcon v-else-if="variant === 'success'" name="check" size="26" />
                        <svg
                            v-else
                            class="app-confirm-dialog__svg-icon"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <circle cx="12" cy="12" r="10" />
                            <line x1="12" y1="16" x2="12" y2="12" />
                            <line x1="12" y1="8" x2="12.01" y2="8" />
                        </svg>
                    </slot>
                </div>

                <div class="app-confirm-dialog__content">
                    <slot name="title">
                        <h3 :id="titleId" class="app-confirm-dialog__title app-dialog-title">
                            {{ title }}
                        </h3>
                        <span v-if="queueCount > 0" class="app-confirm-dialog__queue-badge">
                            +{{ queueCount }} в очереди
                        </span>
                    </slot>

                    <slot name="message">
                        <p
                            v-if="displayMessage"
                            :id="messageId"
                            class="app-confirm-dialog__message app-dialog-message"
                        >
                            {{ displayMessage }}
                        </p>
                    </slot>

                    <slot />
                </div>

                <template #footer>
                    <div class="app-confirm-dialog__actions app-dialog-actions">
                        <slot
                            name="actions"
                            :confirm="handleConfirm"
                            :cancel="handleCancel"
                            :loading="isBusy"
                        >
                            <AppButton
                                type="button"
                                :variant="cancelVariant"
                                class="w-100 h-44 app-confirm-dialog__btn-cancel"
                                :disabled="isBusy"
                                @click="handleCancel"
                            >
                                {{ cancelText }}
                            </AppButton>
                            <AppButton
                                ref="confirmBtnRef"
                                type="button"
                                :variant="resolvedConfirmVariant"
                                class="w-100 h-44 app-confirm-dialog__btn-confirm"
                                :loading="isBusy"
                                @click="handleConfirm"
                            >
                                {{ resolvedConfirmText }}
                            </AppButton>
                        </slot>
                    </div>
                </template>
            </AppDialogSurface>
        </Transition>
    </Teleport>
</template>

<style scoped>
.app-confirm-dialog__icon-wrap {
    width: var(--avatar-size-lg);
    height: var(--avatar-size-lg);
    border-radius: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    transition: transform var(--motion-duration-standard) var(--motion-ease-standard);
}

.app-confirm-dialog__icon-wrap--danger {
    background: var(--status-danger-soft-12);
    color: var(--main-color-red);
}

.app-confirm-dialog__icon-wrap--warning {
    background: var(--surface-control);
    color: var(--interactive-color);
}

.app-confirm-dialog__icon-wrap--primary,
.app-confirm-dialog__icon-wrap--info {
    background: var(--legacy-blue-soft);
    color: var(--interactive-color);
}

.app-confirm-dialog__icon-wrap--success {
    background: var(--status-success-soft);
    color: var(--status-success-text);
}

.app-confirm-dialog__svg-icon {
    width: var(--badge-size-md);
    height: var(--badge-size-md);
}

.app-confirm-dialog__content {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: var(--gap-6);
    width: 100%;
}

.app-confirm-dialog__queue-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: var(--font-size-11);
    font-weight: 600;
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--bg-hover, var(--white-mutted-08));
    color: var(--main-color-mutted-6);
    letter-spacing: 0;
    align-self: center;
}

.app-confirm-dialog__btn-cancel,
.app-confirm-dialog__btn-confirm {
    border-radius: var(--ui-radius);
    font-weight: 600;
}
</style>
