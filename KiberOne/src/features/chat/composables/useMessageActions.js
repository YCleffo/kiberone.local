import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'

export function useMessageActions() {
    const chatStore = useChatStore()
    const modalStore = useModalStore()
    const errorModalStore = useErrorModalStore()

    const deleteMessageWithConfirm = async (message) => {
        if (!message?.id) return false

        return await confirmAction({
            message: `Вы уверены, что хотите удалить сообщение: "${message.text || ''}"?`,
            action: async () => {
                const result = await chatStore.deleteMessages([message.id])
                if (result?.success) {
                    modalStore.closeModal()
                    return result
                } else {
                    errorModalStore.openErrorModal(
                        'Ошибка удаления',
                        'Не удалось удалить сообщение',
                        result?.error || 'Попробуйте повторить позже.'
                    )
                    return false
                }
            },
            successTitle: 'Успешно',
            successMessage: 'Сообщение удалено!'
        })
    }

    return {
        deleteMessageWithConfirm
    }
}
