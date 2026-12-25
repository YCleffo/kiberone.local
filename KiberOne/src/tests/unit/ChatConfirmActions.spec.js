import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useMessageActions } from '@/features/chat/composables/useMessageActions.js'

const mocks = vi.hoisted(() => ({
    clearChatHistory: vi.fn(),
    deleteChat: vi.fn(),
    openErrorModal: vi.fn()
}))
vi.mock('@/features/chat/stores/chatStore.js', () => ({
    useChatStore: () => ({ clearChatHistory: mocks.clearChatHistory, deleteChat: mocks.deleteChat })
}))
vi.mock('@/shared/stores/interface/modalStore.js', () => ({
    useModalStore: () => ({ closeModal: vi.fn() })
}))
vi.mock('@/shared/stores/interface/errorModalStore.js', () => ({
    useErrorModalStore: () => ({ openErrorModal: mocks.openErrorModal })
}))

describe('chat history and deletion confirmations', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        useConfirm().resetConfirmQueue()
        vi.clearAllMocks()
    })

    it('shows the specific destructive action and does nothing on cancel', async () => {
        const confirm = useConfirm()
        const pending = useMessageActions().confirmClearChatHistory({ id: 7, name: 'Group' })
        expect(confirm.state.variant).toBe('danger')
        expect(confirm.state.title).toBe('Очистить историю чата?')
        expect(confirm.state.confirmText).toBe('Очистить историю')
        expect(confirm.state.message).toContain('у всех участников')
        confirm.handleCancel()
        expect(await pending).toBe(false)
        expect(mocks.clearChatHistory).not.toHaveBeenCalled()
    })

    it('clears the captured chat only on confirmation and reports API failures', async () => {
        const confirm = useConfirm()
        const chat = { id: 7, name: 'Group' }
        mocks.clearChatHistory.mockResolvedValueOnce({ success: false, message: 'Доступ запрещён' })
        const pending = useMessageActions().confirmClearChatHistory(chat)
        chat.id = 8
        await confirm.handleConfirm()
        expect(await pending).toBe(false)
        expect(mocks.clearChatHistory).toHaveBeenCalledWith(7)
        expect(mocks.openErrorModal).toHaveBeenCalledWith('Доступ запрещён')
    })

    it('uses a separate confirmation for deleting a chat', async () => {
        const confirm = useConfirm()
        mocks.deleteChat.mockResolvedValueOnce({ success: true })
        const pending = useMessageActions().confirmDeleteChat({ id: 9, name: 'Group' })
        expect(confirm.state.title).toBe('Удалить чат?')
        expect(confirm.state.confirmText).toBe('Удалить чат')
        expect(confirm.state.variant).toBe('danger')
        await confirm.handleConfirm()
        expect(await pending).toBe(true)
        expect(mocks.deleteChat).toHaveBeenCalledWith(9)
    })
})
