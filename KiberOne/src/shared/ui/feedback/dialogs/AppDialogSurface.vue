<script setup>
import { computed, ref } from 'vue'
import { useFocusTrap } from '@/shared/lib/composables/useFocusTrap.js'
import { useBackdropClose } from '@/shared/lib/composables/useBackdropClose.js'
import { hasBlockingDialog, useDialogLayer } from '@/shared/lib/composables/useDialogLayer.js'

const props = defineProps({
    titleId: String,
    label: String,
    role: { type: String, default: 'alertdialog' },
    messageId: { type: String, default: undefined },
    width: { type: String, default: '440px' },
    variant: { type: String, default: 'confirm' },
    cardClass: { type: [String, Array, Object], default: '' },
    closeOnBackdrop: Boolean,
    active: { type: Boolean, default: true },
    blocking: { type: Boolean, default: true },
    closeOnEsc: { type: Boolean, default: true },
    backAction: Function
})
const emit = defineEmits(['backdrop', 'escape'])
const dialogRef = ref(null)
const requestEscape = (event) => {
    if (props.closeOnEsc) emit('escape', event)
}
const { isTop } = useDialogLayer(
    dialogRef,
    () => props.active && props.blocking,
    requestEscape,
    () => {
        if (props.backAction) return props.backAction()
        requestEscape()
        return false
    }
)
const isVisible = computed(
    () => props.active && (props.blocking ? isTop.value : !hasBlockingDialog.value)
)
let lastFocused = null
useFocusTrap(dialogRef, () => isTop.value, {
    restoreFocus: false,
    initialFocus: (container, focusables) => {
        if (focusables.includes(lastFocused)) return lastFocused
        return props.variant === 'form' ? container : focusables[0]
    }
})
defineExpose({ getElement: () => dialogRef.value })
const { handleBackdropPointerDown, handleBackdropPointerCancel, handleBackdropClick } =
    useBackdropClose(
        (event) => {
            if (isVisible.value && props.closeOnBackdrop) emit('backdrop', event)
        },
        { allowProgrammaticClick: props.variant === 'confirm' }
    )
</script>

<template>
    <div
        ref="dialogRef"
        class="app-dialog-surface"
        :class="`app-dialog-surface--${variant}`"
        :role="role"
        :aria-modal="blocking && isVisible ? 'true' : undefined"
        :aria-hidden="!isVisible ? 'true' : undefined"
        :inert="!isVisible ? '' : undefined"
        :data-dialog-inactive="!isVisible ? '' : undefined"
        :aria-label="label"
        :aria-labelledby="titleId"
        :aria-describedby="messageId"
        tabindex="-1"
        @focusin="lastFocused = $event.target"
        @pointerdown.capture="handleBackdropPointerDown"
        @pointercancel="handleBackdropPointerCancel"
        @pointerdown.stop
        @mousedown.stop
        @mouseup.stop
        @click.stop="handleBackdropClick"
    >
        <slot name="background" />
        <slot name="panel">
            <div
                class="app-dialog-surface__layout"
                :style="{ maxWidth: width }"
            >
                <div
                    class="app-dialog-surface__card app-modal-panel"
                    :class="cardClass"
                    :style="{ maxWidth: width }"
                    tabindex="-1"
                    @click.stop
                >
                    <slot />
                </div>
                <div v-if="$slots.footer" class="app-dialog-surface__footer">
                    <slot name="footer" />
                </div>
            </div>
        </slot>
    </div>
</template>

<style scoped>
.app-dialog-surface {
    position: fixed;
    inset: 0;
    width: 100%;
    height: 100%;
    background: var(--overlay-backdrop);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 2147482300;
    padding: var(--padding-24);
    box-sizing: border-box;
    overflow: hidden;
    overscroll-behavior: contain;
    outline: none;
}
.app-dialog-surface[data-dialog-inactive] {
    visibility: hidden !important;
    opacity: 0 !important;
    pointer-events: none !important;
}
.app-dialog-surface__layout {
    display: flex;
    flex-direction: column;
    align-items: center;
    width: 100%;
    min-height: 0;
    max-height: 100%;
    gap: var(--gap-12);
}
.app-dialog-surface__footer {
    width: 100%;
    flex-shrink: 0;
}
.app-dialog-surface__footer:empty,
.app-dialog-surface__footer:has(> .app-form-dialog-actions:empty) {
    display: none;
}
.app-dialog-surface__footer :deep(.sticky__bottom) {
    position: static;
    color: inherit;
}
.app-dialog-surface__footer :deep(.app-form-actions) {
    margin: 0;
}
.app-dialog-surface__card {
    width: 100%;
    max-height: 100%;
    min-height: 0;
    overflow: auto;
    background: var(--surface-primary);
    color: var(--interactive-color);
    border-radius: var(--ui-radius);
    padding: var(--padding-24);
    box-shadow: var(--shadow-elevation-large);
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: var(--gap-12);
    box-sizing: border-box;
    outline: none;
}
.app-dialog-surface--form .app-dialog-surface__card {
    overflow: hidden;
    min-height: 0;
    padding: 0 var(--padding-24) var(--padding-24);
    gap: 0;
    align-items: stretch;
    text-align: left;
}
.app-dialog-surface--search .app-dialog-surface__card {
    padding: 0;
    gap: 0;
    align-items: stretch;
    text-align: left;
}
.app-dialog-surface :deep(.app-dialog-title) {
    font-size: var(--font-size-20);
    font-weight: 700;
    color: var(--interactive-color);
    margin: 0;
    line-height: 1.3;
}
.app-dialog-surface :deep(.app-dialog-message) {
    font-size: var(--font-size-15);
    line-height: 1.5;
    color: var(--text-secondary);
    margin: 0;
    overflow-wrap: anywhere;
}
.app-dialog-surface :deep(.app-dialog-actions) {
    display: flex;
    gap: var(--gap-12);
    width: 100%;
    margin-top: var(--padding-6);
}
.app-dialog-surface__footer :deep(.app-dialog-actions) {
    margin-top: 0;
}
@media (max-width: 1440px) {
    .app-dialog-surface {
        padding: var(--padding-12);
    }
    .app-dialog-surface--form .app-dialog-surface__card {
        padding: 0 var(--padding-12) var(--padding-12);
    }
}
@media (max-width: 768px) {
    .app-dialog-surface {
        padding: var(--padding-6);
    }
}
</style>
