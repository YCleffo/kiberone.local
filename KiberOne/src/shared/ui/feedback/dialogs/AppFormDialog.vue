<script setup>
import { provide, ref, useId } from 'vue'
import AppDialogSurface from './AppDialogSurface.vue'
import AppModalHeader from './AppModalHeader.vue'

const props = defineProps({
    title: { type: String, required: true },
    width: { type: String, default: null },
    cardClass: { type: [String, Array, Object], default: '' },
    bodyClass: { type: [String, Array, Object], default: '' },
    closeOnBackdrop: { type: Boolean, default: true },
    backAction: Function
})

const emit = defineEmits(['close'])
const titleId = `app-form-dialog-${useId()}`
const close = () => emit('close')
const actionsTarget = ref(null)
provide('app-dialog-actions-target', actionsTarget)
</script>

<template>
    <AppDialogSurface
        variant="form"
        role="dialog"
        :title-id="titleId"
        :width="width"
        :card-class="['modal-content', cardClass]"
        :back-action="props.backAction"
        :close-on-backdrop="closeOnBackdrop"
        @backdrop="close"
        @escape="close"
    >
        <AppModalHeader :title="title" :title-id="titleId" @close="close" />
        <div class="modal-body" :class="bodyClass">
            <slot />
        </div>
        <template #footer>
            <div ref="actionsTarget" class="app-form-dialog-actions">
                <slot name="actions" />
            </div>
        </template>
    </AppDialogSurface>
</template>

<style scoped>
.modal-body {
    width: 100%;
    flex: 1 1 auto;
    min-height: 0;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
}
</style>
