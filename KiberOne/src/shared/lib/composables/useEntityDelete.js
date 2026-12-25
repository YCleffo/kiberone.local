import { ref, unref } from 'vue'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'

/**
 * Standardized entity delete flow with confirmAction modal, error handling,
 * loading state and automatic modal close on success.
 *
 * @param {Object} options
 * @param {Function} options.deleteAction - async function (id, entity) => result
 * @param {string|Function} [options.title] - modal confirmation title
 * @param {string|Function} [options.message] - modal confirmation message
 * @param {string|Function} [options.successTitle] - modal success title
 * @param {string|Function} [options.successMessage] - modal success message
 * @param {string} [options.errorMessage] - fallback error message
 * @param {boolean} [options.closeModalOnSuccess=true] - automatically close active modal on success
 * @param {Function} [options.onSuccess] - callback invoked upon successful delete
 */
export function useEntityDelete({
    deleteAction,
    title = 'Удалить?',
    message = 'Вы уверены? Это действие нельзя будет отменить.',
    successTitle = 'Успешно',
    successMessage = 'Удалено',
    errorMessage = 'Не удалось выполнить удаление.',
    closeModalOnSuccess = true,
    onSuccess = null
} = {}) {
    const isDeleting = ref(false)
    const errorModalStore = useErrorModalStore()
    const modalStore = useModalStore()

    const confirmAndDelete = async (entityOrId) => {
        const entity = unref(entityOrId)
        const id = entity && typeof entity === 'object' ? (entity.id ?? entity.value) : entity

        if (!id) {
            errorModalStore.openErrorModal('Невозможно удалить: идентификатор не указан.')
            return false
        }

        const resolvedTitle = typeof title === 'function' ? title(entity) : title
        const resolvedMessage = typeof message === 'function' ? message(entity) : message
        const resolvedSuccessTitle =
            typeof successTitle === 'function' ? successTitle(entity) : successTitle
        const resolvedSuccessMessage =
            typeof successMessage === 'function' ? successMessage(entity) : successMessage
        const modalInstanceId = modalStore.modalInstanceId

        return await confirmAction({
            title: resolvedTitle,
            message: resolvedMessage,
            variant: 'danger',
            confirmText: 'Удалить',
            action: async () => {
                isDeleting.value = true
                try {
                    const result = await deleteAction(id, entity)
                    const isSuccess =
                        result === true ||
                        (result &&
                            (result.success === true || typeof result.success === 'undefined'))

                    if (isSuccess) {
                        if (closeModalOnSuccess && modalStore.modalInstanceId === modalInstanceId) {
                            modalStore.closeModal({ skipGuard: true })
                        }
                        if (typeof onSuccess === 'function') {
                            await onSuccess(result, entity)
                        }
                        return result
                    } else {
                        const msg = result?.message || result?.error || errorMessage
                        errorModalStore.openErrorModal(msg)
                        return false
                    }
                } catch (err) {
                    errorModalStore.openErrorModal(err?.message || errorMessage)
                    return false
                } finally {
                    isDeleting.value = false
                }
            },
            successTitle: resolvedSuccessTitle,
            successMessage: resolvedSuccessMessage
        })
    }

    return {
        isDeleting,
        confirmAndDelete
    }
}
