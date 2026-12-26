import { useMessageHistory } from './messageHistory.js'
import { useMessageSelection } from './messageSelection.js'
import { useChatListLoader } from './chatListLoader.js'
import { useMessageMutations } from './messageMutations.js'
import { CHAT_PAGE_SIZE as PAGE_SIZE } from '@/shared/lib/pagination.js'
import { defineStore } from 'pinia'
import { ref, computed, reactive } from 'vue'
import api from '@/shared/lib/http/axios.js'
import {
    unwrapApiData,
    isSuccessfulResponse,
    getApiErrorMessage
} from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'

import { createChatListRequest } from '@/features/chat/lib/chatListRequest.js'
import { buildMessageReference, decryptMessageContent, normalizeMessage } from '@/features/chat/lib/messagePayload.js'

import { useChatParticipantsStore } from './participantsStore'
import { getChatIdentityUserId } from './chatIdentityState.js'

export const useChatMessagesStore = defineStore('chatMessagesStore', () => {
    const currentChat = ref(null)
    const messages = ref([])
    const IsGroupAdd = ref(0)
    const messagesLoaded = ref(0)
    const replyToMessage = ref(null)
    const editingMessage = ref(null)
    const forwardMessage = ref(null)
    const chats = ref([])
    const isLoadingMessages = ref(false)
    const isGroupChat = ref(false)
    const isReplying = ref(false)
    const lastMessages = ref({})
    const hasMoreMessages = ref(true)
    const hasMoreNewMessages = ref(false)
    const naturalMediaMeta = ref({})
    const MAX_MESSAGES = 500
    const session = {
        selectionVersion: 0,
        windowVersion: 0,
        polledChatId: null,
        afterMessageId: null,
        parkedMessages: new Map(),
        parkedSelections: reactive(new Map())
    }
    const chatListRequest = createChatListRequest()
    const unreadChatsCount = computed(() =>
        chats.value.reduce(
            (count, chat) => count + (Number(chat?.unread_count || 0) > 0 ? 1 : 0),
            0
        )
    )
    const getSelectedMessages = computed(() => [
        ...session.parkedSelections.values(),
        ...messages.value.filter((message) => message.isSelected)
    ].sort((a, b) => Number(a.id) - Number(b.id)))
    const {
        mergeMessages, fetchMessagesFromServer, pollCurrentChat, loadMessages,
        loadMessageContext, loadLatestMessages, trimLatestWindow
    } = useMessageHistory({
        currentChat, messages, messagesLoaded, isLoadingMessages, hasMoreMessages,
        hasMoreNewMessages, session, maxMessages: MAX_MESSAGES, lastMessages,
        updateChatLastMessage: (...args) => updateChatLastMessage(...args),
        handleChatDeleted: (...args) => handleChatDeleted(...args)
    })
    const {
        sortChats, fetchChats, isLoadingChats, chatsError
    } = useChatListLoader({
        currentChat, chats, lastMessages, chatListRequest
    })
    const setCurrentChat = async (chat) => {
        const targetChatId = chat.id
        const version = ++session.selectionVersion
        const windowVersion = ++session.windowVersion
        session.parkedMessages.clear()
        session.parkedSelections.clear()
        session.polledChatId = targetChatId
        session.afterMessageId = null
        currentChat.value = chat
        messages.value = []
        messagesLoaded.value = 0
        isLoadingMessages.value = !chat.is_draft
        hasMoreMessages.value = !chat.is_draft
        hasMoreNewMessages.value = false

        replyToMessage.value = null
        editingMessage.value = null
        forwardMessage.value = null

        const participantsStore = useChatParticipantsStore()
        participantsStore.companionId = null
        if (chat.type === 'dialog') {
            const companionId = chat.companion_id || chat.companion?.id
            if (companionId) {
                participantsStore.companionId = companionId
                void participantsStore.fetchCompanionLastVisit(companionId)
            } else if (!chat.is_draft) {
                void participantsStore.fetchChatParticipants(targetChatId).then((id) => {
                    if (version !== session.selectionVersion || currentChat.value?.id !== targetChatId)
                        return
                    participantsStore.companionId = id
                    return participantsStore.fetchCompanionLastVisit(id)
                })
            }
        }
        if (chat.is_draft) return

        try {
            const initialMessages = await fetchMessagesFromServer(0, PAGE_SIZE)
            if (
                version !== session.selectionVersion ||
                windowVersion !== session.windowVersion ||
                currentChat.value?.id !== targetChatId ||
                !initialMessages
            ) {
                return
            }
            mergeMessages(initialMessages)
            hasMoreMessages.value = initialMessages.length === PAGE_SIZE
            session.afterMessageId = initialMessages.at(-1)?.id ?? 0
        } finally {
            if (version === session.selectionVersion && windowVersion === session.windowVersion &&
                currentChat.value?.id === targetChatId) {
                isLoadingMessages.value = false
            }
        }
    }
    const {
        sendMessageToApiAndEmit, updateMessageApiAndEmit
    } = useMessageMutations({
        currentChat, messages, editingMessage, chats, lastMessages, hasMoreNewMessages,
        parkedMessages: session.parkedMessages, trimLatestWindow,
        promoteDraftChatIfNeeded: (...args) => promoteDraftChatIfNeeded(...args)
    })

    const loadLastMessage = async (chatId) => {
        if (!getChatIdentityUserId()) return null

        try {
            const response = await api.get(`${apiConfig.getLastMessage}?chat_id=${chatId}`)
            const payload = unwrapApiData(response.data)
            const message =
                payload && Object.prototype.hasOwnProperty.call(payload, 'message')
                    ? payload.message
                    : payload
            if (message) {
                lastMessages.value[chatId] = normalizeMessage(message)
            } else {
                lastMessages.value[chatId] = null
            }
        } catch (e) {
            void e
        }
    }

    const updateChatLastMessage = (chatId, lastMessage) => {
        if (!getChatIdentityUserId()) return null

        const chat = chats.value.find((c) => c.id === chatId)
        if (chat) {
            if (lastMessage) {
                chat.last_message = normalizeMessage(lastMessage)
                lastMessages.value[chatId] = chat.last_message
            } else {
                chat.last_message = null
                lastMessages.value[chatId] = null
            }
            sortChats()
        }
    }

    const deleteMessages = async (messageIds) => {
        if (!currentChat.value || !currentChat.value.id) {
            return { success: false, error: 'Чат не выбран' }
        }

        const chatId = currentChat.value.id
        const version = session.selectionVersion
        try {
            const response = await api.post(apiConfig.deleteMessages, {
                message_ids: messageIds,
                chat_id: chatId
            })

            if (isSuccessfulResponse(response)) {
                if (version === session.selectionVersion && currentChat.value?.id === chatId) {
                    const deletedIds = new Set(messageIds.map(String))
                    messages.value = messages.value.filter((message) => !deletedIds.has(String(message.id)))
                    for (const id of deletedIds) session.parkedSelections.delete(id)
                    messagesLoaded.value = messages.value.length
                }
                await loadLastMessage(chatId)
                return { success: true }
            } else {
                return {
                    success: false,
                    error: getApiErrorMessage(response)
                }
            }
        } catch (error) {
            return { success: false, error: getApiErrorMessage(error) }
        }
    }

    const clearChatHistory = async (chatId = currentChat.value?.id) => {
        if (!chatId) return { success: false, message: 'Чат не выбран' }
        try {
            const response = await api.post(apiConfig.clearChatHistory, { chat_id: chatId })
            if (!isSuccessfulResponse(response)) {
                return { success: false, message: getApiErrorMessage(response) }
            }
            chatListRequest.cancel()
        isLoadingChats.value = false
        chatsError.value = false
            lastMessages.value[chatId] = null
            const chat = chats.value.find((item) => String(item.id) === String(chatId))
            if (chat) {
                chat.last_message = null
                chat.unread_count = 0
            }
            if (String(currentChat.value?.id) === String(chatId)) {
                session.selectionVersion++
                session.windowVersion++
                session.parkedMessages.clear()
                session.parkedSelections.clear()
                session.afterMessageId = null
                messages.value = []
                messagesLoaded.value = 0
                replyToMessage.value = null
                editingMessage.value = null
                forwardMessage.value = null
                isLoadingMessages.value = false
                hasMoreMessages.value = false
                hasMoreNewMessages.value = false
            }
            return { success: true }
        } catch (error) {
            return { success: false, message: getApiErrorMessage(error) }
        }
    }

    const deleteChat = async (chatId) => {
        try {
            const response = await api.post(apiConfig.deleteChat, {
                chat_id: chatId
            })

            if (isSuccessfulResponse(response)) {
                chatListRequest.cancel()
                chats.value = chats.value.filter((chat) => chat.id !== chatId)
                if (currentChat.value?.id === chatId) {
                    currentChat.value = null
                    messages.value = []
                }
                return { success: true }
            } else {
                return {
                    success: false,
                    message: getApiErrorMessage(response)
                }
            }
        } catch (error) {
            return { success: false, message: getApiErrorMessage(error) }
        }
    }

    const markAsRead = async (chatId, messageIds) => {
        if (!messageIds.length) return []
        const version = session.selectionVersion
        try {
            const response = await api.post(
                apiConfig.markAsRead,
                { chat_id: chatId, message_ids: messageIds },
                { suppressErrorModal: true, skipUnauthorizedLogout: true, timeout: 10000 }
            )
            if (
                !isSuccessfulResponse(response) ||
                version !== session.selectionVersion ||
                currentChat.value?.id !== chatId
            ) {
                return []
            }
            const confirmed = unwrapApiData(response)?.message_ids ?? []
            const ids = new Set(confirmed.map(Number))
            let markedCount = 0
            for (const message of messages.value) {
                if (
                    ids.has(Number(message.id)) &&
                    message.direction === 'from' &&
                    !message.read_by_me
                ) {
                    message.read_by_me = true
                    markedCount += 1
                }
            }
            const chat = chats.value.find((item) => item.id === chatId)
            if (chat) chat.unread_count = Math.max(0, Number(chat.unread_count || 0) - markedCount)
            return confirmed
        } catch {
            return []
        }
    }

    const setMessageRead = (messageId) => {
        const msg = messages.value.find((m) => m.id === messageId)
        if (msg) msg.read = true
    }

    const markMessagesAsRead = markAsRead

    const assignUsersToChat = async (chatId, userIds) => {
        try {
            const response = await api.post(apiConfig.assignUsersToChat, {
                chat_id: chatId,
                user_ids: userIds
            })
            if (response.data.success) {
                await fetchChats({ force: true })
                return { success: true }
            }
            return {
                success: false,
                message: response.data.error?.message || response.data.message
            }
        } catch (error) {
            return { success: false, error }
        }
    }

    const addChat = async (chatData) => {
        try {
            const response = await api.post(apiConfig.addChat, {
                title: chatData.title ?? null,
                icon: chatData.icon ?? null,
                icon_asset_id: chatData.iconAssetId ?? null,
                is_group: chatData.isGroup ? 1 : 0,
                user_ids: chatData.userIds
            })

            if (!isSuccessfulResponse(response)) {
                return {
                    success: false,
                    message: getApiErrorMessage(response, 'Не удалось создать чат')
                }
            }

            const payload = unwrapApiData(response)
            await fetchChats({ force: true })
            return {
                success: true,
                chatId: payload.chat_id || null,
                existing: Boolean(payload.existing)
            }
        } catch (error) {
            return {
                success: false,
                message: getApiErrorMessage(error, 'Ошибка сети или сервера при создании чата')
            }
        }
    }

    const addChatFormIsGroup = (value) => {
        IsGroupAdd.value = value ? 1 : 0
    }

    const promoteDraftChatIfNeeded = async (chatId) => {
        if (!currentChat.value?.is_draft) {
            return chatId
        }

        const companionId = currentChat.value.companion?.id
        if (!companionId) {
            const errText = 'Не удалось определить собеседника для создания чата'
            throw new Error(errText)
        }

        const createResult = await addChat({
            isGroup: false,
            userIds: [companionId]
        })

        if (!createResult?.success || !createResult?.chatId) {
            const errorReason = createResult?.message || 'Не удалось создать диалог'
            throw new Error(errorReason)
        }

        const realChatId = createResult.chatId

        const realChat = chats.value.find((c) => String(c.id) === String(realChatId))
        if (realChat) {
            currentChat.value = {
                ...realChat,
                companion: currentChat.value.companion
            }
        } else {
            currentChat.value = {
                ...currentChat.value,
                id: realChatId
            }
            delete currentChat.value.is_draft
        }

        return realChatId
    }

    const setReplyToMessage = (msg) => {
        replyToMessage.value = msg
    }
    const clearReplyToMessage = () => {
        replyToMessage.value = null
    }
    const setEditingMessage = (msg) => {
        editingMessage.value = msg
    }
    const clearEditingMessage = () => {
        editingMessage.value = null
    }
    const setForwardMessage = (msg) => {
        forwardMessage.value = msg
    }
    const clearForwardMessage = () => {
        forwardMessage.value = null
    }
    const forwardMessageToChat = async (chatId, message) => {
        if (!chatId || !message) return null

        const mediaUrl =
            message.media_url && message.media_url !== 'none' ? message.media_url : 'none'
        const text = String(message.text || '').trim() || ' '

        return sendMessageToApiAndEmit(chatId, text, mediaUrl, {
            forwardedFrom: message
        })
    }

    const resetChat = () => {
        session.selectionVersion += 1
        session.windowVersion++
        session.parkedMessages.clear()
        session.parkedSelections.clear()
        session.polledChatId = null
        session.afterMessageId = null
        currentChat.value = null
        messages.value = []
        messagesLoaded.value = 0
        replyToMessage.value = null
        editingMessage.value = null
        forwardMessage.value = null
        isLoadingMessages.value = false
        hasMoreMessages.value = true
        hasMoreNewMessages.value = false

        const participantsStore = useChatParticipantsStore()
        participantsStore.companionId = null
    }

    const resetChatSession = () => {
        chatListRequest.cancel()
        resetChat()
    }

    const {
        toggleSelection, resetSelection, setDynamicRangeSelection
    } = useMessageSelection({
        messages, parkedSelections: session.parkedSelections
    })

    // Монотонная база дат: оптимистичные сообщения должны получать строго
    // возрастающие date/created_at, даже если несколько чанков добавляются в одном тике.
    let optimisticDateBase = 0

    // Создаёт оптимистичное сообщение по внутренней схеме стора
    // (_pending/_failed/_retryOptions) и кладёт его в конец текущей ленты.
    const addOptimisticMessage = ({
        chatId,
        text = '',
        mediaIds = null,
        replyTo = null,
        attachments = []
    } = {}) => {
        if (!chatId) return null

        const optimisticAttachments = Array.isArray(attachments) ? attachments : []
        const resolvedMediaIds = Array.isArray(mediaIds)
            ? mediaIds
            : optimisticAttachments.map((item) => item.mediaId).filter(Boolean)

        optimisticDateBase = Math.max(Date.now(), optimisticDateBase + 1)
        const created = new Date(optimisticDateBase)

        const optimisticMessage = {
            id: `temp_${optimisticDateBase}_${Math.random().toString(36).substr(2, 9)}`,
            chat_id: chatId,
            text,
            attachments: optimisticAttachments,
            media_url: optimisticAttachments[0]?.url || 'none',
            reply_to: replyTo ? buildMessageReference(replyTo) : null,
            forwarded_from: null,
            direction: 'to',
            date: created.toISOString(),
            created_at: created.toISOString().replace('T', ' ').split('.')[0],
            read: false,
            delivered: false,
            isSelected: false,
            _pending: true,
            _failed: false,
            _retryOptions: {
                text,
                mediaIds: resolvedMediaIds,
                replyTo,
                optimisticAttachments
            }
        }

        messages.value.push(optimisticMessage)
        return optimisticMessage
    }

    const retrySendMessage = async (msg) => {
        if (!msg || !msg._retryOptions) return

        msg._pending = true
        msg._failed = false

        try {
            const result = await sendMessageToApiAndEmit(
                msg.chat_id,
                msg._retryOptions.text,
                'none',
                {
                    optimisticId: msg.id,
                    mediaIds: msg._retryOptions.mediaIds,
                    replyTo: msg._retryOptions.replyTo,
                    optimisticAttachments:
                        msg._retryOptions.optimisticAttachments || msg.attachments || []
                }
            )
            if (!result?.success) {
                throw new Error(result?.message || 'Сообщение не сохранено')
            }
        } catch {
            msg._pending = false
            msg._failed = true
        }
    }

    const findPendingMessage = (messageId) =>
        messages.value.find((message) => String(message.id) === String(messageId)) ||
        session.parkedMessages.get(String(messageId))

    const removeFailedMessage = (messageId) => {
        const idx = messages.value.findIndex((m) => m.id === messageId)
        if (idx !== -1) {
            messages.value.splice(idx, 1)
        }
    }

    const handleChatDeleted = (chat_id) => {
        const chatId = String(chat_id || '')
        if (!chatId) return

        chatListRequest.cancel()
        chats.value = chats.value.filter((chat) => String(chat.id) !== chatId)
        delete lastMessages.value[chatId]

        if (String(currentChat.value?.id) === chatId) {
            resetChat()
        }
    }

    return {
        currentChat,
        messages,
        IsGroupAdd,
        messagesLoaded,
        replyToMessage,
        editingMessage,
        forwardMessage,
        chats,
        isLoadingMessages,
        isGroupChat,
        isReplying,
        lastMessages,
        hasMoreMessages,
        hasMoreNewMessages,
        naturalMediaMeta,
        unreadChatsCount,
        getSelectedMessages,
        fetchChats,
        isLoadingChats, chatsError,
        pollCurrentChat,
        resetChatSession,
        sortChats,
        setCurrentChat,
        fetchMessagesFromServer,
        loadMessages,
        loadMessageContext,
        loadLatestMessages,
        sendMessageToApiAndEmit,
        updateMessageApiAndEmit,
        loadLastMessage,
        updateChatLastMessage,
        deleteMessages,
        clearChatHistory,
        deleteChat,
        markAsRead,
        markMessagesAsRead,
        setMessageRead,
        assignUsersToChat,
        addChat,
        addChatFormIsGroup,
        promoteDraftChatIfNeeded,
        setReplyToMessage,
        clearReplyToMessage,
        setEditingMessage,
        clearEditingMessage,
        setForwardMessage,
        clearForwardMessage,
        forwardMessageToChat,
        buildMessageReference,
        resetChat,
        toggleSelection,
        resetSelection,
        setDynamicRangeSelection,
        addOptimisticMessage,
        retrySendMessage,
        removeFailedMessage,
        findPendingMessage,
        decryptMessageContent
    }
})
