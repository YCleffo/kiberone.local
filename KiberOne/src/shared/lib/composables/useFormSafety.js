import { onMounted, onUnmounted } from 'vue'
import { confirmAction, useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { registerUnsavedChanges } from '@/shared/lib/unsavedChanges.js'

export function useFormSafety(isDirty, customBeforeClose = null, options = {}) {
    const modalStore = useModalStore()
    const guardModalClose = options.guardModalClose !== false
    let modalInstanceId = null
    let promptPending = false

    const ownsActiveModal = () =>
        modalInstanceId !== null && modalStore.isModalVisible && modalStore.modalInstanceId === modalInstanceId

    const readDirty = () => {
        if (modalInstanceId !== null && !ownsActiveModal()) return false
        try {
            if (typeof isDirty === 'function') return Boolean(isDirty())
            if (isDirty && typeof isDirty === 'object' && 'value' in isDirty) {
                return Boolean(isDirty.value)
            }
            return Boolean(isDirty)
        } catch {
            return false
        }
    }

    const checkSafety = (onConfirm, onCancel = null) => {
        if (readDirty()) {
            if (promptPending) return false
            promptPending = true
            confirmAction({
                title: 'Несохранённые изменения',
                message:
                    'У вас есть несохранённые изменения. Вы уверены, что хотите выйти без сохранения?',
                variant: 'warning',
                confirmText: 'Выйти',
                cancelText: 'Остаться',
                action: () => {
                    onConfirm()
                }
            }).then((confirmed) => {
                if (!confirmed && onCancel) onCancel()
            }).finally(() => {
                promptPending = false
            })
            return false
        }
        onConfirm()
        return true
    }

    const beforeClose = () => {
        if (!ownsActiveModal()) return true
        if (promptPending) return false
        if (customBeforeClose) {
            if (useConfirm().state.isOpen) return false
            const allowed = customBeforeClose()
            if (allowed === false) {
                return false
            }
        }
        if (readDirty()) {
            promptPending = true
            confirmAction({
                title: 'Несохранённые изменения',
                message: 'У вас есть несохранённые изменения. Вы уверены, что хотите закрыть окно?',
                variant: 'warning',
                confirmText: 'Закрыть',
                cancelText: 'Остаться',
                action: () => {
                    if (ownsActiveModal()) modalStore.closeModal({ skipGuard: true })
                }
            }).finally(() => {
                promptPending = false
            })
            return false
        }
        return true
    }

    const handleBeforeUnload = (e) => {
        if (readDirty()) {
            e.preventDefault()
            e.returnValue = ''
        }
    }

    let unregisterUnsaved = null

    onMounted(() => {
        if (guardModalClose && modalStore.isModalVisible) {
            modalInstanceId = modalStore.modalInstanceId
            modalStore.pushOnBeforeCloseHandler(beforeClose)
        }
        window.addEventListener('beforeunload', handleBeforeUnload)
        unregisterUnsaved = registerUnsavedChanges(readDirty)
    })

    onUnmounted(() => {
        if (modalInstanceId !== null) {
            modalStore.popOnBeforeCloseHandler(beforeClose)
        }
        window.removeEventListener('beforeunload', handleBeforeUnload)
        if (unregisterUnsaved) unregisterUnsaved()
    })

    return {
        checkSafety
    }
}
