import { onMounted, onUnmounted } from 'vue'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'

export function useFormSafety(isDirty, customBeforeClose = null) {
    const modalStore = useModalStore()

    const checkSafety = (onConfirm, onCancel = null) => {
        if (isDirty.value) {
            confirmAction({
                title: 'Несохраненные изменения',
                message:
                    'У вас есть несохраненные изменения. Вы уверены, что хотите выйти без сохранения?',
                variant: 'warning',
                confirmText: 'Выйти',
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
        if (isDirty.value) {
            confirmAction({
                title: 'Несохраненные изменения',
                message:
                    'У вас есть несохраненные изменения. Вы уверены, что хотите закрыть окно?',
                variant: 'warning',
                confirmText: 'Закрыть',
                action: () => {
                    modalStore.resetBeforeClose()
                    modalStore.closeModal()
                }
            })
            return false
        }
        return true
    }

    // Перехват закрытия/перезагрузки вкладки браузера
    // Браузеры не позволяют кастомные диалоги в beforeunload — используем стандартный
    const handleBeforeUnload = (e) => {
        if (isDirty.value) {
            e.preventDefault()
            e.returnValue = '' // Обязательно для Chrome
        }
    }

    onMounted(() => {
        modalStore.pushOnBeforeCloseHandler(beforeClose)
        window.addEventListener('beforeunload', handleBeforeUnload)
    })

    onUnmounted(() => {
        modalStore.popOnBeforeCloseHandler(beforeClose)
        window.removeEventListener('beforeunload', handleBeforeUnload)
    })

    return {
        checkSafety
    }
}
