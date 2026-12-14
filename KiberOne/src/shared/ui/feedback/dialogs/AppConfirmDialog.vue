<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'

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
        default: 'danger',
        validator: (val) =>
            ['danger', 'warning', 'primary', 'info', 'success'].includes(val)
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
const dialogRef = ref(null)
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

const titleId = `confirm-title-${Math.random().toString(36).slice(2, 9)}`
const messageId = `confirm-desc-${Math.random().toString(36).slice(2, 9)}`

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

const handleBackdropClick = (event) => {
    if (!props.closeOnBackdrop || isBusy.value) return
    if (event.target === event.currentTarget) {
        handleCancel(event)
    }
}

const handleKeydown = (event) => {
    if (event.key === 'Escape' && props.closeOnEsc && !isBusy.value && props.modelValue) {
        event.stopPropagation()
        handleCancel(event)
    }
}

watch(
    () => props.modelValue,
    (isOpen) => {
        if (typeof window === 'undefined') return
        if (isOpen) {
            window.addEventListener('keydown', handleKeydown)
            nextTick(() => {
                if (dialogRef.value?.focus) {
                    dialogRef.value.focus()
                }
            })
        } else {
            window.removeEventListener('keydown', handleKeydown)
        }
    },
    { immediate: true }
)

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleKeydown)
    }
})
</script>

<template>
    <Teleport :to="teleportTo" :disabled="!teleportTo">
        <Transition name="app-confirm-fade">
            <div
                v-if="modelValue"
                class="app-confirm-dialog__backdrop"
                role="alertdialog"
                aria-modal="true"
                :aria-labelledby="titleId"
                :aria-describedby="displayMessage ? messageId : undefined"
                @click="handleBackdropClick"
            >
                <div
                    ref="dialogRef"
                    class="app-confirm-dialog__card"
                    :class="`app-confirm-dialog__card--${variant}`"
                    :style="{ maxWidth: width }"
                    tabindex="-1"
                    @click.stop
                >
                    
                    <div
                        v-if="showIcon"
                        class="app-confirm-dialog__icon-wrap"
                        :class="`app-confirm-dialog__icon-wrap--${variant}`"
                    >
                        <slot name="icon">
                            <AppIcon
                                v-if="icon"
                                :name="icon"
                                size="28"
                            />
                            <AppIcon
                                v-else-if="variant === 'danger'"
                                name="trash"
                                size="26"
                            />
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
                                <path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                <line x1="12" y1="9" x2="12" y2="13" />
                                <line x1="12" y1="17" x2="12.01" y2="17" />
                            </svg>
                            <AppIcon
                                v-else-if="variant === 'success'"
                                name="check"
                                size="26"
                            />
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
                            <h3 :id="titleId" class="app-confirm-dialog__title">
                                {{ title }}
                            </h3>
                            <span
                                v-if="queueCount > 0"
                                class="app-confirm-dialog__queue-badge"
                            >
                                +{{ queueCount }} в очереди
                            </span>
                        </slot>

                        <slot name="message">
                            <p
                                v-if="displayMessage"
                                :id="messageId"
                                class="app-confirm-dialog__message"
                            >
                                {{ displayMessage }}
                            </p>
                        </slot>

                        <slot />
                    </div>

                    
                    <div class="app-confirm-dialog__actions">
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
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped></style>
