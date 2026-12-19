<template>
    <teleport to="body">
        <transition name="k-scale">
            <div
                v-if="isModalVisible"
                ref="regularModalRef"
                class="modal"
                tabindex="-1"
                @mousedown.stop
                @mouseup.stop
                role="dialog"
                aria-modal="true"
                aria-labelledby="app-modal-title"
                @click.self="closeModal"
                @keydown.enter="handleModalKeyDown"
            >
                <div
                    :class="[
                        'modal-content',
                        'scrollbar',
                        'scrollbar--hidden',
                        modalStore.params?.modalClass,
                        'relative',
                        'f',
                        'fdc',
                        'faic',
                        'fjcs'
                    ]"
                    @click.stop
                >
                    <AppModalHeader
                        :title="modalTitle"
                        title-id="app-modal-title"
                        @close="closeModal"
                    />
                    <div class="modal-body">
                        <component :is="modalContent" v-bind="modalStore.params" />
                    </div>
                </div>
            </div>
        </transition>
    </teleport>
    <AppConfirmDialog
        :model-value="confirmApi.state.isOpen"
        :title="confirmApi.state.title"
        :message="confirmApi.state.message"
        :variant="confirmApi.state.variant"
        :confirm-text="confirmApi.state.confirmText"
        :cancel-text="confirmApi.state.cancelText"
        :loading="confirmApi.state.loading"
        :queue-count="confirmApi.state.queueCount"
        @confirm="confirmApi.handleConfirm"
        @cancel="confirmApi.handleCancel"
        @update:model-value="
            (val) => {
                if (!val) confirmApi.handleCancel()
            }
        "
    />
    <teleport to="body">
        <transition name="k-scale">
            <SystemAlertModal
                v-if="isErrorModalVisible"
                title="Ошибка"
                :message="errorMessage"
                title-id="error-modal-title"
                message-id="error-modal-message"
                backdrop-class="modal__error"
                show-close
                close-on-backdrop
                @close="closeErrorModal"
            />
        </transition>
    </teleport>
</template>

<script setup>
import { computed, ref } from 'vue'
import SystemAlertModal from '@/shared/ui/feedback/dialogs/SystemAlertModal.vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useFocusTrap } from '@/shared/lib/composables/useFocusTrap.js'

const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()
const confirmApi = useConfirm()

const regularModalRef = ref(null)

const isModalVisible = computed(() => modalStore.isModalVisible)
const modalTitle = computed(() => modalStore.modalTitle)
const modalContent = computed(() => modalStore.modalContent)
const isErrorModalVisible = computed(() => errorModalStore.isErrorModalVisible)
const errorMessage = computed(() => errorModalStore.errorMessage)

useFocusTrap(regularModalRef, () => isModalVisible.value)

const closeModal = () => {
    modalStore.closeModal()
}

const handleModalKeyDown = (event) => {
    if (
        event.target.tagName !== 'TEXTAREA' &&
        event.target.tagName !== 'BUTTON' &&
        event.target.tagName !== 'INPUT'
    ) {
        event.preventDefault()
    }
}

const closeErrorModal = () => {
    errorModalStore.closeErrorModal()
}
</script>

<style scoped>
.modal__system-backdrop,
.modal__error {
    position: fixed;
    inset: 0;
    padding: var(--padding-16);
    background: var(--overlay-backdrop);
    display: flex;
    justify-content: center;
    align-items: center;

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(2px);
    }
}

.modal__error {
    z-index: 2147482200;
}

.modal__error__content {
    width: min(520px, 100%);
    max-height: 100%;
    overflow: auto;
    background: var(--surface-primary);
    color: var(--interactive-color);
    padding: var(--padding-24);
    border-radius: var(--ui-radius);
    text-align: center;
    box-shadow: 0 16px 48px var(--black-mutted-4);
}

.modal__error__content h3 {
    font-size: var(--font-size-20);
    text-transform: uppercase;
}

.modal__error__content p {
    font-size: var(--font-size-18);
    overflow-wrap: anywhere;
}

.modal {
    z-index: 2147482000;
    position: fixed;
    inset: 0;
    padding: var(--padding-24);
    overflow: hidden;
    overscroll-behavior: contain;
    background: var(--overlay-backdrop);
    display: flex;
    justify-content: center;
    align-items: center;
}

.madal-msg {
    font-size: var(--font-size-18);
}

.modal__header {
    color: var(--interactive-color);
    text-align: left;
    flex-shrink: 0;
    width: 100%;
    top: 0;
    background-color: var(--surface-primary);
    position: relative;
    padding: var(--padding-24);
    z-index: 99999999999999;
}

.modal-body {
    width: 100%;
    flex: 1 1 auto;
    min-height: 0;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
}

.modal-content {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    width: 100%;
    max-height: 100%;
    min-height: 0;
    background: var(--surface-primary);
    color: var(--interactive-color);
    padding: 0 var(--padding-24) var(--padding-24) var(--padding-24);
    border-radius: var(--ui-radius);
    overscroll-behavior: contain;
}

@media (max-width: 1440px) {
    .modal {
        padding: var(--padding-12);
    }

    .modal-content {
        width: 100%;
        max-height: 100%;
        padding: 0 var(--padding-12) var(--padding-12) var(--padding-12);
    }

    .modal__header {
        padding: var(--padding-12);
    }
}

@media (max-width: 768px) {
    .modal {
        padding: var(--padding-6);
    }

    .modal-content {
        width: 100%;
        max-height: 100%;
        padding: 0 var(--padding-12) var(--padding-12) var(--padding-12);
    }
}

.modal-content.profile-modal {
    width: min(920px, 100%);
    max-width: 920px;
    max-height: min(820px, 100%);
}

.modal-content.modal-content--student-profile {
    width: min(1400px, 100%);
    height: min(720px, 100%);
    max-height: min(720px, 100%);
    overflow: hidden;
}

.modal-content--student-profile .modal-body {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    min-height: 0;
    overflow: hidden;
}
</style>
