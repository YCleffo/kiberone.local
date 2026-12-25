<template>
    <teleport :to="getDialogPortalTarget()">
        <transition name="k-modal">
            <AppFormDialog
                v-if="isModalVisible"
                class="modal"
                :title="modalTitle"
                :width="modalStore.params?.modalWidth || null"
                :card-class="modalStore.params?.modalClass"
                :back-action="closeModal"
                @close="closeModal"
            >
                <component
                    :is="modalContent"
                    :key="modalStore.modalInstanceId"
                    v-bind="contentParams"
                />
            </AppFormDialog>
        </transition>
    </teleport>
    <AppPreviewModalHost />
    <AppConfirmDialog
        :model-value="confirmApi.state.isOpen"
        :title="confirmApi.state.title"
        :message="confirmApi.state.message"
        :variant="confirmApi.state.variant"
        :confirm-text="confirmApi.state.confirmText"
        :cancel-text="confirmApi.state.cancelText"
        :loading="confirmApi.state.loading"
        :queue-count="confirmApi.state.queueCount"
        :auto-close="false"
        @confirm="confirmApi.handleConfirm"
        @cancel="confirmApi.handleCancel"
    />
    <teleport :to="getDialogPortalTarget()">
        <transition name="k-modal">
            <SystemAlertModal
                v-if="isErrorModalVisible"
                title="Ошибка"
                :message="errorMessage"
                title-id="error-modal-title"
                message-id="error-modal-message"
                backdrop-class="modal__error"
                show-close
                close-on-backdrop
                :back-action="closeErrorModal"
                @close="closeErrorModal"
            />
        </transition>
    </teleport>
</template>

<script setup>
import { getDialogPortalTarget } from '@/shared/lib/composables/useDialogLayer.js'
import { computed } from 'vue'
import AppFormDialog from '@/shared/ui/feedback/dialogs/AppFormDialog.vue'
import AppPreviewModalHost from '@/app/app-shell/AppPreviewModalHost.vue'
import SystemAlertModal from '@/shared/ui/feedback/dialogs/SystemAlertModal.vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'

const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()
const confirmApi = useConfirm()

const isModalVisible = computed(() => modalStore.isModalVisible)
const modalTitle = computed(() => modalStore.modalTitle)
const modalContent = computed(() => modalStore.modalContent)
const contentParams = computed(() => {
    const params = { ...modalStore.params }
    delete params.modalClass
    delete params.modalWidth
    return params
})
const isErrorModalVisible = computed(() => errorModalStore.isErrorModalVisible)
const errorMessage = computed(() => errorModalStore.errorMessage)

const closeModal = () => {
    return modalStore.closeModal()
}
const closeErrorModal = () => {
    errorModalStore.closeErrorModal()
    return true
}
</script>

<style scoped>
:deep(.app-dialog-surface__layout:has(> .modal-content.profile-modal)) {
    max-width: 920px;
}

:deep(.app-dialog-surface__layout:has(> .modal-content--student-profile)) {
    max-width: 1400px;
}

:deep(.modal-content.profile-modal) {
    width: min(920px, 100%);
    max-width: 920px;
    max-height: min(820px, 100%);
}

:deep(.modal-content.modal-content--student-profile) {
    width: min(1400px, 100%);
    height: min(720px, 100%);
    max-height: min(720px, 100%);
    overflow: hidden;
}

:deep(.modal-content--student-profile .modal-body) {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    min-height: 0;
    overflow: hidden;
}
</style>
