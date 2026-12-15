import { describe, it, expect, beforeEach, vi } from 'vitest'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import apiConfig from '@/apiConfig'
import { createStorageMock, setupTestPinia } from '@/tests/helpers'

import api from '@/shared/lib/http/axios.js'

vi.mock('@/shared/lib/http/axios.js', async () => {
    const { createAxiosMock } = await vi.importActual('@/tests/helpers')
    return { default: createAxiosMock() }
})

vi.mock('@/features/student/stores/userStore.js', () => ({
    useUserStore: () => ({
        restoreSession: vi.fn(),
        user: { id: 1 }
    })
}))

// We need parentStore to let us change selectedChild to trigger the watch
let currentSelectedChild = { id: 2 }
vi.mock('@/features/parent/stores/parentStore.js', () => ({
    useParentStore: () => ({
        restoreSession: vi.fn(),
        get selectedChild() {
            return currentSelectedChild
        },
        set selectedChild(val) {
            currentSelectedChild = val
        }
    })
}))

vi.mock('@/app/stores/interface/toastStore.js', () => ({
    useToastStore: () => ({
        addToast: vi.fn()
    })
}))

describe('chatStore tests', () => {
    beforeEach(() => {
        Object.defineProperty(globalThis, 'localStorage', {
            value: createStorageMock(),
            configurable: true
        })
        Object.defineProperty(globalThis, 'sessionStorage', {
            value: createStorageMock(),
            configurable: true
        })
        setupTestPinia()
        vi.clearAllMocks()
        currentSelectedChild = { id: 2 }
    })

    it('setCurrentChat resets reply, editing, and forward messages', async () => {
        const store = useChatStore()

        store.replyToMessage = { id: 10, text: 'Reply' }
        store.editingMessage = { id: 11, text: 'Edit' }
        store.forwardMessage = { id: 12, text: 'Forward' }

        api.get.mockResolvedValue({
            data: {
                success: true,
                data: []
            }
        })

        await store.setCurrentChat({ id: 5, type: 'group' })

        expect(store.replyToMessage).toBeNull()
        expect(store.editingMessage).toBeNull()
        expect(store.forwardMessage).toBeNull()
    })

    it('loads chats over HttpOnly cookie sessions without a readable bearer token', async () => {
        const store = useChatStore()
        expect(store.currentUser).toBe(1)
        api.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    chats: [{ id: 7, unread_count: 2 }],
                    me_id: 100001
                }
            }
        })

        await store.fetchChats()

        expect(api.get.mock.calls[0][0]).toBe(apiConfig.getChats)
        expect(store.chats).toHaveLength(1)
        expect(store.chatAuthUserId).toBe(100001)
    })

    it('polls an empty chat from zero and does not skip messages behind a local send', async () => {
        const store = useChatStore()
        const reply = (messages) => ({ data: { success: true, data: { messages } } })
        const message = (id) => ({ id, chat_id: 5, user_id: 2, text: `Message ${id}` })
        api.get.mockResolvedValueOnce(reply([]))
        await store.setCurrentChat({ id: 5, type: 'group' })
        store.messages = [{ ...message(11), user_id: 1, direction: 'to' }]
        api.get.mockResolvedValueOnce(reply([message(10), { ...message(11), user_id: 1 }]))

        const { signal } = new AbortController()
        await store.pollCurrentChat(signal)
        expect(api.get).toHaveBeenLastCalledWith(
            apiConfig.getMessagesAfter,
            expect.objectContaining({
                params: { chat_id: 5, limit: 100, after_id: 0 },
                signal
            })
        )
        expect(store.messages.map(({ id }) => id)).toEqual([10, 11])

        api.get.mockResolvedValueOnce(reply([]))
        await store.pollCurrentChat(signal)
        expect(api.get.mock.lastCall[1].params.after_id).toBe(11)
    })

    it('ignores a late response after switching to another chat and back', async () => {
        const store = useChatStore()
        const reply = (id, chatId) => ({
            data: { success: true, data: { messages: [{ id, chat_id: chatId, text: String(id) }] } }
        })
        let finishOldRequest
        api.get.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    finishOldRequest = resolve
                })
        )
        const first = store.setCurrentChat({ id: 5, type: 'group' })
        api.get.mockResolvedValueOnce(reply(7, 6))
        await store.setCurrentChat({ id: 6, type: 'group' })
        api.get.mockResolvedValueOnce(reply(8, 5))
        await store.setCurrentChat({ id: 5, type: 'group' })
        finishOldRequest(reply(1, 5))
        await first
        expect(store.messages.map(({ id }) => id)).toEqual([8])
        expect(store.isLoadingMessages).toBe(false)
    })

    it('reconciles deleted messages without clearing an in-flight send or acting on malformed data', async () => {
        const store = useChatStore()
        const message = { id: 10, chat_id: 5, user_id: 2, text: 'Keep this message' }
        api.get.mockResolvedValueOnce({
            data: { success: true, data: { messages: [message, { ...message, id: 11 }] } }
        })
        await store.setCurrentChat({ id: 5, type: 'group' })
        store.messages.push({ id: 'temp_12', chat_id: 5, _pending: true })
        const { signal } = new AbortController()

        api.get.mockResolvedValueOnce({ data: '<html>Unexpected server response</html>' })
        await expect(store.pollCurrentChat(signal, true)).rejects.toThrow()
        expect(store.messages.map(({ id }) => id)).toEqual([10, 11, 'temp_12'])

        api.get.mockResolvedValueOnce({ data: { success: true, data: { messages: [message] } } })
        await store.pollCurrentChat(signal, true)
        expect(store.messages.map(({ id }) => id)).toEqual([10, 'temp_12'])
    })

    it('clears individual unread messages only after the server confirms them', async () => {
        const store = useChatStore()
        store.currentChat = { id: 5 }
        store.chats = [{ id: 5, unread_count: 2 }]
        store.messages = [
            { id: 10, direction: 'from', read: true, read_by_me: false },
            { id: 11, direction: 'from', read: false, read_by_me: false }
        ]
        api.post.mockRejectedValueOnce(new Error('Offline'))
        expect(await store.markMessagesAsRead(5, [10])).toEqual([])
        expect(store.messages[0].read_by_me).toBe(false)
        expect(store.unreadChatsCount).toBe(1)

        api.post.mockResolvedValueOnce({ data: { success: true, data: { message_ids: [10] } } })
        expect(await store.markMessagesAsRead(5, [10, 11])).toEqual([10])
        expect(store.messages[0].read_by_me).toBe(true)
        expect(store.messages[1].read_by_me).toBe(false)
        expect(store.chats[0].unread_count).toBe(1)
    })

    it('uses server-decoded message text instead of displaying legacy ciphertext', async () => {
        const store = useChatStore()
        api.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    messages: [
                        {
                            id: 15,
                            chat_id: 5,
                            user_id: 2,
                            encrypted_text: 'VTJGc2RHVmtYMTIzNDU2Nw==',
                            text: 'Привет',
                            created_at: '2026-06-24 12:00:00',
                            read: false,
                            attachments: []
                        }
                    ]
                }
            }
        })

        await store.setCurrentChat({ id: 5, type: 'group', unread_count: 1 })

        expect(store.messages).toHaveLength(1)
        expect(store.messages[0].text).toBe('Привет')
    })

    it('setCurrentChat with draft chat does not fetch messages from server', async () => {
        const store = useChatStore()
        const draftChat = {
            id: 'draft_99',
            is_draft: true,
            type: 'dialog',
            name: 'Draft Companion',
            companion: { id: 99, first_name: 'Draft', last_name: 'Companion' }
        }

        api.get.mockClear()
        await store.setCurrentChat(draftChat)

        expect(store.currentChat).toEqual(draftChat)
        expect(store.messages).toEqual([])
        expect(store.isLoadingMessages).toBe(false)
        expect(store.companionId).toBe(99)
        // Should NOT call getMessages for draft
        const getMessagesCalls = api.get.mock.calls.filter(([url]) =>
            String(url).includes(apiConfig.getMessages)
        )
        expect(getMessagesCalls).toHaveLength(0)
    })

    it('promoteDraftChatIfNeeded promotes a draft chat to real chat', async () => {
        const store = useChatStore()
        const draftChat = {
            id: 'draft_42',
            is_draft: true,
            type: 'dialog',
            name: 'Ivan Petrov',
            companion: { id: 42, first_name: 'Ivan', last_name: 'Petrov' }
        }
        await store.setCurrentChat(draftChat)

        api.post.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    chat_id: 105,
                    existing: false
                }
            }
        })
        api.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    chats: [{ id: 105, name: 'Ivan Petrov', type: 'dialog', companion_id: 42 }]
                }
            }
        })

        const realChatId = await store.promoteDraftChatIfNeeded('draft_42')
        expect(realChatId).toBe(105)
        expect(store.currentChat.id).toBe(105)
        expect(store.currentChat.is_draft).toBeUndefined()
    })

    it('edits an existing message via PATCH and preserves attachments', async () => {
        const store = useChatStore()
        store.currentChat = { id: 5, type: 'group' }
        store.messages = [
            {
                id: 10,
                chat_id: 5,
                text: 'Старый текст',
                attachments: [{ id: 1, url: '/uploads/file.png' }],
                media_url: '/uploads/file.png',
                created_at: '2026-06-24 12:00:00',
                direction: 'to'
            }
        ]
        store.lastMessages = {
            5: { id: 10, text: 'Старый текст', chat_id: 5 }
        }
        store.editingMessage = { id: 10, text: 'Старый текст' }
        api.patch.mockResolvedValue({
            data: {
                success: true,
                data: {
                    message: {
                        id: 10,
                        chat_id: 5,
                        user_id: 1,
                        text: 'Новый текст',
                        encrypted_text: 'Новый текст',
                        attachments: [{ id: 1, url: '/uploads/file.png' }],
                        created_at: '2026-06-24 12:00:00'
                    }
                }
            }
        })

        const result = await store.updateMessageApiAndEmit(10, '  Новый текст  ')

        expect(api.patch).toHaveBeenCalledWith(apiConfig.updateMessage(10), {
            encrypted_text: 'Новый текст',
            text: 'Новый текст',
            content: 'Новый текст'
        })
        expect(result.success).toBe(true)
        expect(store.messages[0].id).toBe(10)
        expect(store.messages[0].text).toBe('Новый текст')
        expect(store.messages[0].attachments).toEqual([{ id: 1, url: '/uploads/file.png' }])
        expect(store.lastMessages[5].text).toBe('Новый текст')
        expect(store.editingMessage).toBeNull()
    })

    it('keeps editing state and returns error when message update fails', async () => {
        const store = useChatStore()
        store.editingMessage = { id: 10, text: 'Старый текст' }
        api.patch.mockRejectedValue({
            response: {
                status: 403,
                data: { success: false, error: { message: 'Редактировать можно только своё сообщение' } }
            }
        })

        const result = await store.updateMessageApiAndEmit(10, 'Новый текст')

        expect(result).toMatchObject({
            success: false,
            message: 'Редактировать можно только своё сообщение'
        })
        expect(store.editingMessage).toEqual({ id: 10, text: 'Старый текст' })
    })
})
