import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import {
    CHAT_PAGE_SIZE as PAGE_SIZE,
    CHAT_CONTEXT_PAGE_SIZE,
    CHAT_CONTEXT_MIN,
    CHAT_CONTEXT_MAX
} from '@/shared/lib/pagination.js'
import { handleApiError } from '@/features/chat/lib/chatErrors.js'
import { normalizeMessage, unwrapMessageList } from '@/features/chat/lib/messagePayload.js'
import { getChatIdentityUserId } from './chatIdentityState.js'

const serverId = (message) => {
    const id = Number(message?.id)
    return Number.isSafeInteger(id) && id > 0 ? id : null
}

function historyBounds(messages) {
    let first = null
    let last = 0
    for (const message of messages) {
        const id = serverId(message)
        if (id === null) continue
        if (first === null || id < first) first = id
        if (id > last) last = id
    }
    return { first, last }
}

export function useMessageHistory({
    currentChat,
    messages,
    messagesLoaded,
    isLoadingMessages,
    hasMoreMessages,
    hasMoreNewMessages,
    session,
    maxMessages,
    lastMessages,
    updateChatLastMessage,
    handleChatDeleted
}) {
    const requestContext = () => ({
        chatId: currentChat.value?.id,
        selectionVersion: session.selectionVersion,
        windowVersion: session.windowVersion
    })
    const isCurrent = (request) =>
        request.chatId === currentChat.value?.id &&
        request.selectionVersion === session.selectionVersion &&
        request.windowVersion === session.windowVersion

    function parkLocalMessages() {
        for (const message of messages.value) {
            if (serverId(message) === null) session.parkedMessages.set(String(message.id), message)
        }
    }

    function parkSelections(items) {
        for (const message of items) {
            if (message.isSelected && serverId(message) !== null) {
                session.parkedSelections.set(String(message.id), message)
            }
        }
    }

    function restoreLocalMessages() {
        const ids = new Set(messages.value.map((message) => String(message.id)))
        for (const [id, message] of session.parkedMessages) {
            if (!ids.has(id)) messages.value.push(message)
        }
        session.parkedMessages.clear()
        messagesLoaded.value = messages.value.length
    }

    function mergeMessages(incomingMessages, { replace = false } = {}) {
        const incoming = Array.isArray(incomingMessages) ? incomingMessages : []
        if (!incoming.length && !replace) return 0
        const previous = new Map(messages.value.map((message) => [String(message.id), message]))
        if (replace) parkSelections(messages.value)
        const byId = replace ? new Map() : new Map(previous)
        for (const message of incoming) {
            const id = String(message.id)
            const localId = message.client_message_id && message.direction === 'to' ? String(message.client_message_id) : null
            const existing = previous.get(id) || session.parkedSelections.get(id)
            if (localId && localId !== id) {
                byId.delete(localId)
                session.parkedMessages.delete(localId)
            }
            session.parkedSelections.delete(id)
            byId.set(id, {
                ...existing,
                ...message,
                read_by_me: existing?.read_by_me || message.read_by_me,
                isSelected: Boolean(existing?.isSelected),
                selectionAnimationIndex: existing?.selectionAnimationIndex ?? null
            })
        }
        messages.value = [...byId.values()].sort(
            (a, b) => (serverId(a) ?? Infinity) - (serverId(b) ?? Infinity)
        )
        messagesLoaded.value = messages.value.length
        return incoming.filter((message) => !previous.has(String(message.id))).length
    }

    function replaceWindow(items, { older, newer }) {
        parkLocalMessages()
        mergeMessages(items, { replace: true })
        hasMoreMessages.value = older
        hasMoreNewMessages.value = newer
        if (!newer) {
            restoreLocalMessages()
            session.polledChatId = currentChat.value?.id
            session.afterMessageId = historyBounds(messages.value).last
        }
    }

    function trimWindow(direction) {
        const persisted = messages.value.filter((message) => serverId(message) !== null)
        if (persisted.length <= maxMessages) return
        if (direction === 'older') {
            parkLocalMessages()
            parkSelections(persisted.slice(maxMessages))
            messages.value = persisted.slice(0, maxMessages)
            hasMoreNewMessages.value = true
        } else {
            const local = messages.value.filter((message) => serverId(message) === null)
            parkSelections(persisted.slice(0, -maxMessages))
            messages.value = [...persisted.slice(-maxMessages), ...local]
            hasMoreMessages.value = true
        }
        messagesLoaded.value = messages.value.length
    }

    function trimLatestWindow() {
        if (!hasMoreNewMessages.value) trimWindow('newer')
        messagesLoaded.value = messages.value.length
    }

    async function fetchMessagesFromServer(offset, limit = PAGE_SIZE) {
        const chatId = currentChat.value?.id
        if (!chatId) return []
        try {
            const response = await api.get(
                `${apiConfig.getMessages}?chat_id=${chatId}&offset=${offset}&limit=${limit}`
            )
            const entries = unwrapMessageList(response.data, null)
            if (entries === null) throw new Error('Некорректный ответ при загрузке чата')
            return entries.map(normalizeMessage)
        } catch (error) {
            handleApiError(error, 'Загрузка сообщений')
            return null
        }
    }

    async function pollCurrentChat(signal, refreshRecent = false) {
        const chat = currentChat.value
        if (!chat?.id || chat.is_draft || isLoadingMessages.value || signal.aborted) return false
        const request = requestContext()
        const cursor = session.polledChatId === chat.id ? session.afterMessageId : null
        const knownIds = new Set(
            [...messages.value, ...session.parkedSelections.values()].map(serverId)
        )
        let isSnapshot = cursor === null || refreshRecent
        const getMessages = async (snapshot) => {
            const response = await api.get(
                snapshot ? apiConfig.getMessages : apiConfig.getMessagesAfter,
                {
                    params: {
                        chat_id: chat.id,
                        limit: PAGE_SIZE,
                        ...(snapshot ? {} : { after_id: cursor })
                    },
                    signal,
                    timeout: 10000,
                    skipUnauthorizedLogout: true,
                    suppressErrorModal: true
                }
            )
            const entries = unwrapMessageList(response.data, null)
            if (entries === null) throw new Error('Некорректный ответ при обновлении чата')
            return entries
        }
        try {
            let incoming = await getMessages(isSnapshot)
            if (
                isSnapshot &&
                cursor !== null &&
                incoming.length === PAGE_SIZE &&
                serverId(incoming[0]) > Number(cursor)
            ) {
                if (signal.aborted || !isCurrent(request)) return false
                isSnapshot = false
                incoming = await getMessages(false)
            }
            if (signal.aborted || !isCurrent(request)) return false
            // A navigation to the latest page can reset the polling cursor while a request is in flight.
            if (session.polledChatId === chat.id && session.afterMessageId !== cursor) return false

            session.polledChatId = chat.id
            session.afterMessageId = Math.max(serverId(incoming.at(-1)) || 0, Number(cursor || 0))
            const detached = hasMoreNewMessages.value
            if (isSnapshot) {
                const receivedIds = new Set(incoming.map(serverId))
                const firstId = incoming.length === PAGE_SIZE ? serverId(incoming[0]) : 1
                messages.value = messages.value.filter((message) => {
                    const id = serverId(message)
                    return id === null || id < firstId || !knownIds.has(id) || receivedIds.has(id)
                })
                for (const [key, message] of session.parkedSelections) {
                    const id = serverId(message)
                    if (id >= firstId && knownIds.has(id) && !receivedIds.has(id)) {
                        session.parkedSelections.delete(key)
                    }
                }
                messagesLoaded.value = messages.value.length
                if (!detached && incoming.length < PAGE_SIZE) hasMoreMessages.value = false
            }
            if (!detached && cursor === null) hasMoreMessages.value = incoming.length === PAGE_SIZE
            if (incoming.length) {
                // A background poll may see the newest page while the active window is historical.
                // Update overlapping rows, but never append a separate range to the visible window.
                const activeIds = new Set(messages.value.map(serverId))
                const updates = detached
                    ? incoming.filter((message) => activeIds.has(serverId(message)))
                    : incoming
                mergeMessages(updates.map(normalizeMessage))
                const latest = incoming.at(-1)
                if (Number(latest.id) >= Number(lastMessages.value[chat.id]?.id || 0)) {
                    updateChatLastMessage(chat.id, latest)
                }
            }
            return !isSnapshot && incoming.length === PAGE_SIZE
        } catch (error) {
            if (signal.aborted || !isCurrent(request)) return false
            if (error.response?.status === 403 || error.response?.status === 404) {
                handleChatDeleted(chat.id)
                return false
            }
            throw error
        }
    }

    async function loadMessages({ direction, trim = true }) {
        if (!getChatIdentityUserId() || !currentChat.value?.id || isLoadingMessages.value) return 0
        if (direction !== 'older' && direction !== 'newer') return 0
        if (direction === 'older' && !hasMoreMessages.value) return 0
        if (direction === 'newer' && !hasMoreNewMessages.value) return 0

        const bounds = historyBounds(messages.value)
        if (bounds.first === null) return 0
        const request = requestContext()
        isLoadingMessages.value = true
        try {
            const url =
                direction === 'older'
                    ? `${apiConfig.getMessagesBefore}?chat_id=${request.chatId}&before_id=${bounds.first}&limit=${PAGE_SIZE}`
                    : `${apiConfig.getMessagesAfter}?chat_id=${request.chatId}&after_id=${bounds.last}&limit=${PAGE_SIZE}`
            const response = await api.get(url)
            if (!isCurrent(request)) return 0
            const entries = unwrapMessageList(response.data, null)
            if (entries === null) throw new Error('Некорректный ответ при загрузке истории')
            const added = mergeMessages(entries.map(normalizeMessage))

            if (direction === 'older') hasMoreMessages.value = entries.length === PAGE_SIZE
            else hasMoreNewMessages.value = entries.length === PAGE_SIZE
            if (trim) trimWindow(direction)
            if (direction === 'newer' && !hasMoreNewMessages.value) {
                restoreLocalMessages()
                // Resume polling from the latest contiguous history page.
                session.polledChatId = request.chatId
                session.afterMessageId = historyBounds(messages.value).last
            }
            return added
        } catch (error) {
            if (isCurrent(request)) handleApiError(error, 'Загрузка истории сообщений')
            return 0
        } finally {
            if (isCurrent(request)) isLoadingMessages.value = false
        }
    }

    async function loadMessageContext(messageId, limit = CHAT_CONTEXT_PAGE_SIZE) {
        if (!currentChat.value?.id || !messageId) return []
        const existing = messages.value.find((message) => String(message.id) === String(messageId))
        if (existing) return [existing]

        session.windowVersion++
        const request = requestContext()
        isLoadingMessages.value = true
        const contextLimit = Math.min(
            CHAT_CONTEXT_MAX,
            Math.max(CHAT_CONTEXT_MIN, Number(limit) || CHAT_CONTEXT_PAGE_SIZE)
        )
        try {
            const response = await api.get(apiConfig.getMessageContext, {
                params: { chat_id: request.chatId, message_id: messageId, limit: contextLimit }
            })
            if (!isCurrent(request)) return []
            const entries = unwrapMessageList(response.data, null)
            const target =
                entries?.findIndex((message) => String(message.id) === String(messageId)) ?? -1
            if (target < 0) return []
            const sideLimit = Math.floor((contextLimit - 1) / 2)
            const normalized = entries.map(normalizeMessage)
            replaceWindow(normalized, {
                older: target >= sideLimit,
                newer: entries.length - target - 1 >= sideLimit
            })
            return normalized
        } catch (error) {
            if (isCurrent(request)) handleApiError(error, 'Загрузка контекста сообщения')
            return []
        } finally {
            if (isCurrent(request)) isLoadingMessages.value = false
        }
    }

    async function loadLatestMessages() {
        if (!currentChat.value?.id || currentChat.value.is_draft) return false
        if (!hasMoreNewMessages.value && !isLoadingMessages.value) return true
        session.windowVersion++
        const request = requestContext()
        isLoadingMessages.value = true
        try {
            const latest = await fetchMessagesFromServer(0, PAGE_SIZE)
            if (!isCurrent(request) || latest === null) return false
            replaceWindow(latest, { older: latest.length === PAGE_SIZE, newer: false })
            return true
        } finally {
            if (isCurrent(request)) isLoadingMessages.value = false
        }
    }

    return {
        mergeMessages,
        fetchMessagesFromServer,
        pollCurrentChat,
        loadMessages,
        loadMessageContext,
        loadLatestMessages,
        trimLatestWindow
    }
}
