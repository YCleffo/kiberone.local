import { onMounted, onUnmounted } from 'vue'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { registerUnsavedChanges } from '@/shared/lib/unsavedChanges.js'

export function useFormSafety(isDirty, customBeforeClose = null, options = {}) {
    const modalStore = useModalStore()
    const guardModalClose = options.guardModalClose !== false

    const readDirty = () => {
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
            })
            return false
        }
        onConfirm()
        return true
    }

    const beforeClose = () => {
        if (customBeforeClose) {
            const allowed = customBeforeClose()
            if (allowed === false) {
                return false
            }
        }
        if (readDirty()) {
            confirmAction({
                title: 'Несохранённые изменения',
                message: 'У вас есть несохранённые изменения. Вы уверены, что хотите закрыть окно?',
                variant: 'warning',
                confirmText: 'Закрыть',
                cancelText: 'Остаться',
                action: () => {
                    modalStore.resetBeforeClose()
                    modalStore.closeModal()
                }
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
        if (guardModalClose) {
            modalStore.pushOnBeforeCloseHandler(beforeClose)
        }
        window.addEventListener('beforeunload', handleBeforeUnload)
        unregisterUnsaved = registerUnsavedChanges(readDirty)
    })

    onUnmounted(() => {
        if (guardModalClose) {
            modalStore.popOnBeforeCloseHandler(beforeClose)
        }
        window.removeEventListener('beforeunload', handleBeforeUnload)
        if (unregisterUnsaved) unregisterUnsaved()
    })

    return {
        checkSafety
    }
}
