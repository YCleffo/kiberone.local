import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'

export function useMessageActions() {
    const chatStore = useChatStore()
    const modalStore = useModalStore()
    const errorModalStore = useErrorModalStore()

    const deleteMessageWithConfirm = async (message) => {
        if (!message?.id) return false

        return await confirmAction({
            title: 'Удалить сообщение?',
            variant: 'danger',
            confirmText: 'Удалить',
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

    const confirmClearChatHistory = (chat) => {
        if (!chat?.id) return false
        const chatId = chat.id
        return confirmAction({
            title: 'Очистить историю чата?',
            message: `Все сообщения чата «${chat.name || chat.title || 'Чат'}» будут удалены у всех участников. Восстановить их не получится.`,
            variant: 'danger',
            confirmText: 'Очистить историю',
            action: async () => {
                const result = await chatStore.clearChatHistory(chatId)
                if (!result?.success) {
                    errorModalStore.openErrorModal(result?.message || 'Не удалось очистить историю чата.')
                    return false
                }
                return true
            },
            successMessage: 'История чата очищена.'
        })
    }

    const confirmDeleteChat = (chat) => {
        if (!chat?.id) return false
        const chatId = chat.id
        return confirmAction({
            title: 'Удалить чат?',
            message: `Чат «${chat.name || chat.title || 'Чат'}» и все его сообщения будут удалены у всех участников. Восстановить их не получится.`,
            variant: 'danger',
            confirmText: 'Удалить чат',
            action: async () => {
                const result = await chatStore.deleteChat(chatId)
                if (!result?.success) {
                    errorModalStore.openErrorModal(result?.message || 'Не удалось удалить чат.')
                    return false
                }
                return true
            },
            successMessage: 'Чат удалён.'
        })
    }

    return { deleteMessageWithConfirm, confirmClearChatHistory, confirmDeleteChat }
}
