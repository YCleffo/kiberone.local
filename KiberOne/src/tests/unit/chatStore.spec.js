import { describe, it, expect, beforeEach, vi } from 'vitest'
import { useAuthStore } from '@/app/stores/authStore.js'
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

vi.mock('@/shared/stores/interface/toastStore.js', () => ({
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
        useAuthStore().setSession({ account: { id: 1, actor_type: 'staff' }, validated: true })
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

    it('deduplicates initial chat list loads and keeps a foreground request alive after polling aborts', async () => {
        const store = useChatStore()
        const controller = new AbortController()
        let finish
        api.get.mockImplementationOnce(() => new Promise((resolve) => { finish = resolve }))
        const background = store.fetchChats({ signal: controller.signal, background: true })
        const foreground = store.fetchChats()
        await vi.waitFor(() => expect(api.get).toHaveBeenCalledTimes(1))
        controller.abort()
        expect(await background).toBe(false)
        expect(api.get.mock.calls[0][1].signal.aborted).toBe(false)
        finish({ data: { success: true, data: { chats: [{ id: 9 }] } } })
        expect(await foreground).toBe(true)
        expect(store.chats.map((chat) => chat.id)).toEqual([9])
        expect(await store.fetchChats({ background: true })).toBe(true)
        expect(api.get).toHaveBeenCalledTimes(1)
    })

    it('ignores a stale chat list after a forced refresh', async () => {
        const store = useChatStore()
        let finishOld
        api.get.mockImplementationOnce(() => new Promise((resolve) => { finishOld = resolve }))
        const old = store.fetchChats()
        await vi.waitFor(() => expect(api.get).toHaveBeenCalledTimes(1))
        api.get.mockResolvedValueOnce({ data: { success: true, data: { chats: [{ id: 3 }] } } })
        expect(await store.fetchChats({ force: true })).toBe(true)
        finishOld({ data: { success: true, data: { chats: [{ id: 2 }] } } })
        expect(await old).toBe(false)
        expect(store.chats.map((chat) => chat.id)).toEqual([3])
    })

    it('clears only the confirmed chat, including when another chat is selected', async () => {
        const store = useChatStore()
        store.currentChat = { id: 2 }
        store.messages = [{ id: 20, text: 'Keep me' }]
        store.chats = [{ id: 1, unread_count: 2, last_message: { id: 10 } }, { id: 2 }]
        store.lastMessages = { 1: { id: 10 }, 2: { id: 20 } }
        api.post.mockResolvedValueOnce({ data: { success: true } })
        expect(await store.clearChatHistory(1)).toEqual({ success: true })
        expect(api.post).toHaveBeenCalledWith(apiConfig.clearChatHistory, { chat_id: 1 })
        expect(store.messages.map((message) => message.id)).toEqual([20])
        expect(store.lastMessages[1]).toBeNull()
        expect(store.chats.find((chat) => chat.id === 1).unread_count).toBe(0)
        api.post.mockResolvedValueOnce({ data: { success: false, message: 'Forbidden' } })
        expect((await store.clearChatHistory(2)).success).toBe(false)
        expect(store.messages).toHaveLength(1)
        api.post.mockResolvedValueOnce({ data: { success: true } })
        expect((await store.clearChatHistory(2)).success).toBe(true)
        expect(store.messages).toEqual([])
        expect(store.currentChat.id).toBe(2)
        expect(store.hasMoreMessages).toBe(false)
    })

    it('keeps both directions pageable when the cached history is trimmed', async () => {
        const store = useChatStore()
        const messages = (start, end) => Array.from({ length: end - start + 1 }, (_, index) => ({
            id: start + index, chat_id: 5, user_id: 2, text: 'History'
        }))
        const reply = (items) => ({ data: { success: true, data: { messages: items } } })
        api.get.mockResolvedValueOnce(reply(messages(501, 600)))
        await store.setCurrentChat({ id: 5, type: 'group' })
        store.messages = messages(101, 600)
        store.hasMoreNewMessages = false
        api.get.mockResolvedValueOnce(reply(messages(1, 100)))
        expect(await store.loadMessages({ direction: 'older' })).toBe(100)
        expect(store.messages.map(({ id }) => id)).toEqual(messages(1, 500).map(({ id }) => id))
        expect(store.hasMoreNewMessages).toBe(true)

        store.hasMoreMessages = false
        api.get.mockResolvedValueOnce(reply(messages(501, 600)))
        expect(await store.loadMessages({ direction: 'newer' })).toBe(100)
        expect(store.messages.map(({ id }) => id)).toEqual(messages(101, 600).map(({ id }) => id))
        expect(store.hasMoreMessages).toBe(true)
    })

    it('keeps a trimmed historical window contiguous while polling new messages and restores parked local sends', async () => {
        const store = useChatStore()
        const entries = (start, end) => Array.from({ length: end - start + 1 }, (_, index) => ({
            id: start + index, chat_id: 5, user_id: 2, text: 'History'
        }))
        const reply = (messages) => ({ data: { success: true, data: { messages } } })
        const ids = () => store.messages.map(({ id }) => id)
        store.chats = [{ id: 5 }]
        api.get.mockResolvedValueOnce(reply(entries(501, 600)))
        await store.setCurrentChat({ id: 5, type: 'group' })
        expect(store.hasMoreNewMessages).toBe(false)
        store.messages = [...entries(101, 600), { id: 'temp_local', chat_id: 5, _pending: true }]
        api.get.mockResolvedValueOnce(reply(entries(1, 100)))
        await store.loadMessages({ direction: 'older' })
        expect(ids()).toEqual(entries(1, 500).map(({ id }) => id))
        expect(store.findPendingMessage('temp_local')._pending).toBe(true)

        const { signal } = new AbortController()
        api.get.mockResolvedValueOnce(reply(entries(601, 601)))
        await store.pollCurrentChat(signal)
        expect(ids()).toEqual(entries(1, 500).map(({ id }) => id))
        expect(store.lastMessages[5].id).toBe(601)
        api.get.mockResolvedValueOnce(reply(entries(502, 601)))
        await store.pollCurrentChat(signal, true)
        expect(ids()).toEqual(entries(1, 500).map(({ id }) => id))

        api.get.mockResolvedValueOnce(reply(entries(501, 600)))
        await store.loadMessages({ direction: 'newer' })
        expect(api.get.mock.lastCall[0]).toContain('after_id=500')
        expect(ids()).toEqual(entries(101, 600).map(({ id }) => id))
        api.get.mockResolvedValueOnce(reply(entries(601, 601)))
        await store.loadMessages({ direction: 'newer' })
        expect(ids()).toEqual([...entries(102, 601).map(({ id }) => id), 'temp_local'])
        expect(store.hasMoreNewMessages).toBe(false)
        api.get.mockResolvedValueOnce(reply(entries(602, 602)))
        await store.pollCurrentChat(signal)
        expect(api.get.mock.lastCall[1].params.after_id).toBe(601)
        expect(ids().slice(-3)).toEqual([601, 602, 'temp_local'])
    })

    it('replaces disjoint context and ignores an in-flight poll instead of creating a gap', async () => {
        const store = useChatStore()
        const entries = (start, end) => Array.from({ length: end - start + 1 }, (_, index) => ({
            id: start + index, chat_id: 5, user_id: 2, text: 'History'
        }))
        const reply = (messages) => ({ data: { success: true, data: { messages } } })
        api.get.mockResolvedValueOnce(reply(entries(701, 800)))
        await store.setCurrentChat({ id: 5, type: 'group' })
        store.messages.push({ id: 'temp_local', chat_id: 5, _pending: true })

        let finishPoll
        api.get.mockImplementationOnce(() => new Promise((resolve) => { finishPoll = resolve }))
        const poll = store.pollCurrentChat(new AbortController().signal)
        api.get.mockResolvedValueOnce(reply(entries(1, 59)))
        expect(await store.loadMessageContext(30)).toHaveLength(59)
        expect(store.messages.map(({ id }) => id)).toEqual(entries(1, 59).map(({ id }) => id))
        expect(store.hasMoreNewMessages).toBe(true)
        finishPoll(reply(entries(801, 801)))
        await poll
        expect(store.messages.at(-1).id).toBe(59)

        api.get.mockResolvedValueOnce(reply(entries(702, 801)))
        expect(await store.loadLatestMessages()).toBe(true)
        expect(store.messages.map(({ id }) => id)).toEqual([...entries(702, 801).map(({ id }) => id), 'temp_local'])
        expect(store.hasMoreNewMessages).toBe(false)
        expect(store.isLoadingMessages).toBe(false)
    })

    it('uses the persisted tail for pagination and rejects outdated context jumps', async () => {
        const store = useChatStore()
        const entry = (id) => ({ id, chat_id: 5, text: 'History' })
        const reply = (messages) => ({ data: { success: true, data: { messages } } })
        api.get.mockResolvedValueOnce(reply([entry(100)]))
        await store.setCurrentChat({ id: 5, type: 'group' })
        let finishFirst
        api.get.mockImplementationOnce(() => new Promise((resolve) => { finishFirst = resolve }))
        const first = store.loadMessageContext(10)
        const context = Array.from({ length: 59 }, (_, i) => entry(i + 201))
        api.get.mockResolvedValueOnce(reply(context))
        await store.loadMessageContext(230)
        finishFirst(reply([entry(10)]))
        expect(await first).toEqual([])
        expect(store.messages[0].id).toBe(201)
        store.messages.push({ id: 'temp_local', chat_id: 5, _pending: true })
        api.get.mockResolvedValueOnce(reply([entry(260)]))
        await store.loadMessages({ direction: 'newer' })
        expect(api.get.mock.lastCall[0]).toContain('after_id=259')
        expect(store.messages.at(-2).id).toBe(260)
        expect(store.messages.at(-1).id).toBe('temp_local')
    })

    it('cancels a pending context jump when the user requests the latest page', async () => {
        const store = useChatStore()
        const reply = (id) => ({ data: { success: true, data: { messages: [{ id, chat_id: 5 }] } } })
        api.get.mockResolvedValueOnce(reply(100))
        await store.setCurrentChat({ id: 5, type: 'group' })
        let finishContext
        api.get.mockImplementationOnce(() => new Promise((resolve) => { finishContext = resolve }))
        const context = store.loadMessageContext(10)
        api.get.mockResolvedValueOnce(reply(101))
        expect(await store.loadLatestMessages()).toBe(true)
        finishContext(reply(10))
        expect(await context).toEqual([])
        expect(store.messages.map(({ id }) => id)).toEqual([101])
        expect(store.isLoadingMessages).toBe(false)
    })

    it('preserves selected messages across a context jump and restores their selection on return', async () => {
        const store = useChatStore()
        const reply = (messages) => ({ data: { success: true, data: { messages } } })
        const record = (id) => ({ id, chat_id: 5, text: 'History' })
        api.get.mockResolvedValueOnce(reply([record(99), record(100)]))
        await store.setCurrentChat({ id: 5, type: 'group' })
        store.setDynamicRangeSelection(99, 100)
        expect(store.getSelectedMessages.map(({ id }) => id)).toEqual([99, 100])

        api.get.mockResolvedValueOnce(reply(Array.from({ length: 59 }, (_, i) => record(i + 1))))
        await store.loadMessageContext(30)
        expect(store.getSelectedMessages.map(({ id }) => id)).toEqual([99, 100])
        expect(store.messages.some((message) => message.isSelected)).toBe(false)
        api.get.mockResolvedValueOnce(reply([record(99), record(100)]))
        await store.loadLatestMessages()
        expect(store.messages.every((message) => message.isSelected)).toBe(true)
        store.resetSelection()
        expect(store.getSelectedMessages).toEqual([])
    })

    it('adds and removes repeated selection ranges without losing the previous selection', async () => {
        const store = useChatStore()
        api.get.mockResolvedValueOnce({ data: { success: true, data: { messages: Array.from({ length: 10 }, (_, index) => ({ id: index + 1, chat_id: 5 })) } } })
        await store.setCurrentChat({ id: 5, type: 'group' })
        const selectedIds = () => store.getSelectedMessages.map(({ id }) => id)
        const baseline = () => new Map(store.getSelectedMessages.map((message) => [message.id, message]))
        store.toggleSelection(1)
        const add = { baseline: baseline(), select: true }
        store.setDynamicRangeSelection(4, 7, add)
        expect(selectedIds()).toEqual([1, 4, 5, 6, 7])
        store.setDynamicRangeSelection(4, 6, add)
        expect(selectedIds()).toEqual([1, 4, 5, 6])
        const remove = { baseline: baseline(), select: false }
        store.setDynamicRangeSelection(5, 6, remove)
        expect(selectedIds()).toEqual([1, 4])
        store.setDynamicRangeSelection(5, 5, remove)
        expect(selectedIds()).toEqual([1, 4, 6])
    })

    it('does not insert a newly sent message into a detached historical window', async () => {
        const store = useChatStore()
        const reply = (messages) => ({ data: { success: true, data: { messages } } })
        api.get.mockResolvedValueOnce(reply([{ id: 500, chat_id: 5, text: 'Latest' }]))
        await store.setCurrentChat({ id: 5, type: 'group' })
        store.messages.push({ id: 'temp_send', chat_id: 5, _pending: true })
        const context = Array.from({ length: 59 }, (_, i) => ({ id: i + 1, chat_id: 5, text: 'History' }))
        api.get.mockResolvedValueOnce(reply(context))
        await store.loadMessageContext(30)
        api.post.mockResolvedValueOnce({ data: { success: true, data: {
            message: { id: 501, chat_id: 5, text: 'Sent', created_at: '2026-12-19T10:00:00+05:00' }
        } } })
        expect((await store.sendMessageToApiAndEmit(5, 'Sent', 'none', { optimisticId: 'temp_send' })).success).toBe(true)
        expect(store.messages.at(-1).id).toBe(59)
        expect(store.findPendingMessage('temp_send')).toBeUndefined()
        expect(store.lastMessages[5].id).toBe(501)
        api.get.mockResolvedValueOnce(reply([{ id: 500, chat_id: 5 }, { id: 501, chat_id: 5 }]))
        await store.loadLatestMessages()
        expect(store.messages.map(({ id }) => id)).toEqual([500, 501])
    })

    it('does not trim the current history when forwarding a message to another chat', async () => {
        const store = useChatStore()
        api.get.mockResolvedValueOnce({ data: { success: true, data: { messages: [] } } })
        await store.setCurrentChat({ id: 5, type: 'group' })
        store.messages = Array.from({ length: 600 }, (_, index) => ({
            id: index + 1, chat_id: 5, text: 'History'
        }))
        api.post.mockResolvedValueOnce({ data: { success: true, data: {
            message: { id: 700, chat_id: 6, created_at: '2026-12-19T10:00:00+05:00' }
        } } })
        expect((await store.forwardMessageToChat(6, store.messages[0])).success).toBe(true)
        expect(store.messages).toHaveLength(600)
        expect(store.messages[0].id).toBe(1)
        expect(store.lastMessages[6].id).toBe(700)
    })

    it('discards a context response after leaving and reopening the same chat', async () => {
        const store = useChatStore()
        const reply = (messages) => ({ data: { success: true, data: { messages } } })
        api.get.mockResolvedValue(reply([]))
        await store.setCurrentChat({ id: 5, type: 'group' })
        let finish
        api.get.mockImplementationOnce(() => new Promise((resolve) => { finish = resolve }))
        const context = store.loadMessageContext(10)
        await store.setCurrentChat({ id: 6, type: 'group' })
        await store.setCurrentChat({ id: 5, type: 'group' })
        finish(reply([{ id: 10, chat_id: 5, user_id: 2, text: 'Stale' }]))
        expect(await context).toEqual([])
        expect(store.messages).toEqual([])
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

        api.post.mockResolvedValueOnce({ status: 200, headers: {}, data: { success: true, data: { message_ids: [10] } } })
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
            status: 200,
            headers: {},
            data: {
                success: true,
                data: {
                    chat_id: 105,
                    existing: false
                }
            }
        })
        api.get.mockResolvedValueOnce({
            status: 200,
            headers: {},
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
