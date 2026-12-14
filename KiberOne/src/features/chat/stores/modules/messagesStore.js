import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData, isSuccessfulResponse, getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { encryptText, decryptText } from '@/features/chat/lib/crypto.js'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useChatNotificationSettingsStore } from '../chatNotificationSettingsStore'
import { useChatConnectivityStore } from './connectivityStore'
import { useChatParticipantsStore } from './participantsStore'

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
    const hasMoreNewMessages = ref(true)
    const naturalMediaMeta = ref({})
    const attachmentSelectionState = ref({})

    const MAX_MESSAGES = 500
    const PAGE_SIZE = 100
    const MESSAGE_PAYLOAD_KIND = 'kiberone.chat.message.v1'
    let selectionVersion = 0
    let chatListVersion = 0
    let polledChatId = null
    let afterMessageId = null

    const unreadChatsCount = computed(() =>
        chats.value.reduce(
            (count, chat) => count + (Number(chat?.unread_count || 0) > 0 ? 1 : 0),
            0
        )
    )

    const getSelectedMessages = computed(() => messages.value.filter((msg) => msg.isSelected))

    const handleApiError = (error, contextLabel) => {
        if (error && (error.name === 'CanceledError' || error.message === 'canceled')) {
            return
        }
        const toastStore = useToastStore()
        if (error.response) {
            const serverMessage =
                error.response.data?.message || error.response.data?.error?.message
            const status = error.response.status
            let userFriendlyMsg = `${contextLabel}: `
            if (status === 403) {
                userFriendlyMsg += 'Доступ запрещен'
            } else if (status === 404) {
                userFriendlyMsg += 'Не найдено'
            } else {
                userFriendlyMsg += serverMessage || 'Произошла ошибка на сервере'
            }
            toastStore.addToast({
                groupKey: 'chat-error',
                message: userFriendlyMsg,
                formatMessage: (count) => {
                    const extra = Math.max(0, count - 1)
                    const suffix = extra > 0 ? ` (+${extra})` : ''
                    return `${userFriendlyMsg}${suffix}`
                },
                duration: 2500
            })
            schoolConsole.error(`Ошибка интерфейса чата: ${contextLabel}`, {
                status,
                data: error.response.data
            })
        } else if (error.request) {
            schoolConsole.warn(`Транспортная ошибка чата: ${contextLabel}`, error.message)
            toastStore.addToast({
                groupKey: 'chat-network-error',
                message: `${contextLabel}: нет соединения с сервером`,
                duration: 3500
            })
        } else {
            schoolConsole.error(`Ошибка чата: ${contextLabel}`, error.message)
            toastStore.addToast({
                groupKey: 'chat-client-error',
                message: `${contextLabel}: не удалось выполнить действие`,
                duration: 3500
            })
        }
    }

    const getMessageAuthorLabel = (message = {}) => {
        const connectivityStore = useChatConnectivityStore()
        if (message.author) return message.author
        if (message.user?.name) return message.user.name
        if (
            message.direction === 'to' ||
            message.user_id === connectivityStore.getChatIdentityUserId()
        )
            return 'Вы'
        return 'Участник'
    }

    const buildMessageReference = (message = {}) => ({
        id: message.id || null,
        chat_id: message.chat_id || null,
        author: getMessageAuthorLabel(message),
        text: String(message.text || '').trim(),
        media_url: message.media_url || 'none',
        created_at: message.created_at || message.date || null
    })

    const buildEncryptedMessageText = (text, options = {}) => {
        const rawText = typeof text === 'string' ? text : ''
        const trimmed = rawText.trim()
        const hasMeta = options.replyTo || options.forwardedFrom

        // If the message has no user-visible text (e.g. voice or media-only message),
        // we encode it as structured JSON payload with text: '' so that encrypted_text
        // sent to the backend is never whitespace-only (which fails Yii2 required/trim validator with HTTP 400).
        if (!trimmed || hasMeta) {
            return JSON.stringify({
                kind: MESSAGE_PAYLOAD_KIND,
                text: trimmed,
                reply_to: options.replyTo ? buildMessageReference(options.replyTo) : null,
                forwarded_from: options.forwardedFrom
                    ? buildMessageReference(options.forwardedFrom)
                    : null
            })
        }

        return rawText
    }

    const parseDecryptedMessageText = (decryptedText) => {
        const fallback = {
            text: decryptedText || '',
            reply_to: null,
            forwarded_from: null
        }

        if (!decryptedText || typeof decryptedText !== 'string') {
            return fallback
        }

        try {
            const parsed = JSON.parse(decryptedText)
            if (!parsed || parsed.kind !== MESSAGE_PAYLOAD_KIND) {
                return fallback
            }

            return {
                text: parsed.text || '',
                reply_to: parsed.reply_to || null,
                forwarded_from: parsed.forwarded_from || null
            }
        } catch {
            return fallback
        }
    }

    const decryptMessageContent = (messageOrEncryptedText) => {
        const serverText =
            messageOrEncryptedText && typeof messageOrEncryptedText === 'object'
                ? messageOrEncryptedText.text
                : null
        const encryptedText =
            messageOrEncryptedText && typeof messageOrEncryptedText === 'object'
                ? messageOrEncryptedText.encrypted_text
                : messageOrEncryptedText
        const decryptedText =
            typeof serverText === 'string'
                ? serverText
                : encryptedText
                    ? decryptText(encryptedText)
                    : ''
        return parseDecryptedMessageText(decryptedText || '')
    }

    const normalizeAttachments = (attachments) =>
        Array.isArray(attachments)
            ? attachments.filter((attachment) => attachment && attachment.url)
            : []

    const normalizeMessage = (msg) => {
        const connectivityStore = useChatConnectivityStore()
        const senderId = msg.user_id || msg.sender_id
        const content = decryptMessageContent(msg)
        const attachments = normalizeAttachments(msg.attachments)
        const mediaUrl = attachments[0]?.url || msg.media_url || 'none'
        const isMe = senderId === connectivityStore.getChatIdentityUserId()
        return {
            ...msg,
            attachments,
            media_url: mediaUrl,
            date: msg.created_at ? msg.created_at.replace(' ', 'T') : null,
            text: content.text,
            reply_to: content.reply_to,
            forwarded_from: content.forwarded_from,
            isSelected: false,
            selectionAnimationIndex: null,
            direction: isMe ? 'to' : 'from',
            read: Boolean(msg.read),
            delivered: isMe ? Boolean(msg.delivered || msg.read) : undefined
        }
    }

    const unwrapMessageList = (payload, fallback = []) => {
        const data = unwrapApiData(payload)
        if (Array.isArray(data)) return data
        if (Array.isArray(data?.messages)) return data.messages
        return fallback
    }

    const mergeMessages = (incomingMessages, { trim = false } = {}) => {
        const incoming = Array.isArray(incomingMessages) ? incomingMessages : []
        if (!incoming.length) return 0

        const previousState = new Map(
            messages.value.map((msg) => [
                String(msg.id),
                {
                    isSelected: Boolean(msg.isSelected),
                    selectionAnimationIndex: msg.selectionAnimationIndex ?? null
                }
            ])
        )

        const byId = new Map(messages.value.map((msg) => [String(msg.id), msg]))

        incoming.forEach((message) => {
            const id = String(message.id)
            const state = previousState.get(id)
            byId.set(id, {
                ...byId.get(id),
                ...message,
                read_by_me: byId.get(id)?.read_by_me || message.read_by_me,
                isSelected: state?.isSelected || false,
                selectionAnimationIndex: state?.selectionAnimationIndex ?? null
            })
        })

        const merged = Array.from(byId.values()).sort(
            (a, b) => (Number(a.id) || Infinity) - (Number(b.id) || Infinity)
        )
        messages.value = trim && merged.length > MAX_MESSAGES ? merged.slice(-MAX_MESSAGES) : merged
        messagesLoaded.value = messages.value.length

        return incoming.filter((msg) => !previousState.has(String(msg.id))).length
    }

    const sortChats = () => {
        chats.value.sort((a, b) => {
            const dateA = new Date(a.last_message?.created_at || 0)
            const dateB = new Date(b.last_message?.created_at || 0)
            return dateB - dateA
        })
    }

    const fetchChats = async ({ signal, background = false } = {}) => {
        const connectivityStore = useChatConnectivityStore()
        const userId = connectivityStore.currentUser
        const version = ++chatListVersion
        const latestAtStart = { ...lastMessages.value }

        try {
            const response = await api.get(apiConfig.getChats, {
                params: { with_latest: 1 },
                signal,
                suppressErrorModal: background,
                ...(background ? { timeout: 10000 } : {})
            })
            if (signal?.aborted || connectivityStore.currentUser !== userId) return false
            if (version !== chatListVersion) return true
            const payload = unwrapApiData(response.data)
            const rawChats = Array.isArray(payload)
                ? payload
                : Array.isArray(payload?.chats)
                    ? payload.chats
                    : null
            if (!rawChats) return false
            const meIdFromResponse = Array.isArray(payload) ? payload[0]?.me_id : payload?.me_id
            if (meIdFromResponse) {
                connectivityStore.applyChatIdentityUserId(meIdFromResponse, {
                    reconnectIfConnected: true
                })
            }
            chats.value = rawChats.map((chat) => {
                if (
                    Object.hasOwn(chat, 'last_message') &&
                    lastMessages.value[chat.id] === latestAtStart[chat.id]
                ) {
                    lastMessages.value[chat.id] = chat.last_message
                        ? normalizeMessage(chat.last_message)
                        : null
                }
                return { ...chat, unread_count: Number(chat.unread_count || 0) }
            })
            connectivityStore.subscribeToKnownChats()
            return true
        } catch (error) {
            if (!background && !signal?.aborted && version === chatListVersion) {
                handleApiError(error, 'Загрузка списка чатов')
            }
            return false
        }
    }

    const setCurrentChat = async (chat) => {
        const targetChatId = chat.id
        const version = ++selectionVersion
        polledChatId = targetChatId
        afterMessageId = null
        currentChat.value = chat
        messages.value = []
        messagesLoaded.value = 0
        isLoadingMessages.value = !chat.is_draft
        hasMoreMessages.value = !chat.is_draft
        hasMoreNewMessages.value = !chat.is_draft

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
                    if (version !== selectionVersion || currentChat.value?.id !== targetChatId) return
                    participantsStore.companionId = id
                    return participantsStore.fetchCompanionLastVisit(id)
                })
            }
        }
        if (chat.is_draft) return

        try {
            const connectivityStore = useChatConnectivityStore()
            const initialMessages = await fetchMessagesFromServer(0, PAGE_SIZE)
            if (version !== selectionVersion || currentChat.value?.id !== targetChatId || !initialMessages) {
                return
            }
            mergeMessages(initialMessages)
            hasMoreMessages.value = initialMessages.length === PAGE_SIZE
            afterMessageId = initialMessages.at(-1)?.id ?? 0

            connectivityStore.joinChatRoom(chat.id)
        } finally {
            if (version === selectionVersion && currentChat.value?.id === targetChatId) {
                isLoadingMessages.value = false
            }
        }
    }

    const fetchMessagesFromServer = async (offset, limit = PAGE_SIZE) => {
        if (!currentChat.value || !currentChat.value.id) {
            return []
        }

        try {
            const response = await api.get(
                `${apiConfig.getMessages}?chat_id=${currentChat.value.id}&offset=${offset}&limit=${limit}`
            )
            const messages = unwrapMessageList(response.data, null)
            if (messages === null) throw new Error('Некорректный ответ при загрузке чата')
            return messages.map(normalizeMessage)
        } catch (error) {
            handleApiError(error, 'Загрузка сообщений')
            return null
        }
    }

    const pollCurrentChat = async (signal, refreshRecent = false) => {
        const chat = currentChat.value
        if (!chat?.id || chat.is_draft || isLoadingMessages.value || signal.aborted) return false
        const version = selectionVersion
        const cursor = polledChatId === chat.id ? afterMessageId : null
        let isSnapshot = cursor === null || refreshRecent
        const knownIds = isSnapshot ? new Set(messages.value.map((message) => Number(message.id))) : null
        const getMessages = async (snapshot) => {
            const response = await api.get(snapshot ? apiConfig.getMessages : apiConfig.getMessagesAfter, {
                params: { chat_id: chat.id, limit: PAGE_SIZE, ...(snapshot ? {} : { after_id: cursor }) },
                signal,
                timeout: 10000,
                skipUnauthorizedLogout: true,
                suppressErrorModal: true
            })
            const messages = unwrapMessageList(response.data, null)
            if (messages === null) throw new Error('Некорректный ответ при обновлении чата')
            return messages
        }
        try {
            let incoming = await getMessages(isSnapshot)
            if (
                isSnapshot && cursor !== null && incoming.length === PAGE_SIZE &&
                Number(incoming[0].id) > Number(cursor)
            ) {
                // A full recent page can start after our cursor when catching up from a long pause.
                isSnapshot = false
                if (signal.aborted || version !== selectionVersion) return false
                incoming = await getMessages(false)
            }
            if (signal.aborted || version !== selectionVersion || currentChat.value?.id !== chat.id) {
                return false
            }
            polledChatId = chat.id
            afterMessageId = Math.max(Number(incoming.at(-1)?.id || 0), Number(cursor || 0))
            if (isSnapshot) {
                const receivedIds = new Set(incoming.map((message) => Number(message.id)))
                const firstId = incoming.length === PAGE_SIZE ? Number(incoming[0].id) : 1
                messages.value = messages.value.filter((message) => {
                    const id = Number(message.id)
                    return id < firstId || !knownIds.has(id) || receivedIds.has(id) || !Number.isFinite(id)
                })
                messagesLoaded.value = messages.value.length
                if (incoming.length < PAGE_SIZE) hasMoreMessages.value = false
            }
            if (cursor === null) hasMoreMessages.value = incoming.length === PAGE_SIZE
            if (incoming.length) {
                mergeMessages(incoming.map(normalizeMessage))
                const latest = incoming.at(-1)
                if (Number(latest.id) >= Number(lastMessages.value[chat.id]?.id || 0)) {
                    updateChatLastMessage(chat.id, latest)
                }
            }
            return !isSnapshot && incoming.length === PAGE_SIZE
        } catch (error) {
            if (signal.aborted || version !== selectionVersion || currentChat.value?.id !== chat.id) {
                return false
            }
            if (error.response?.status === 403 || error.response?.status === 404) {
                handleIncomingChatDeleted(chat.id)
                return false
            }
            throw error
        }
    }

    const loadMessages = async ({ direction, trim = true }) => {
        const connectivityStore = useChatConnectivityStore()
        if (!connectivityStore.getChatIdentityUserId()) return null

        if (!messages.value.length || isLoadingMessages.value) return

        if (direction === 'older' && !hasMoreMessages.value) return
        if (direction === 'newer' && !hasMoreNewMessages.value) return

        const version = selectionVersion
        isLoadingMessages.value = true

        try {
            const msgId =
                direction === 'older'
                    ? messages.value[0].id
                    : messages.value[messages.value.length - 1].id

            const url =
                direction === 'older'
                    ? `${apiConfig.getMessagesBefore}?chat_id=${currentChat.value.id}&before_id=${msgId}&limit=${PAGE_SIZE}`
                    : `${apiConfig.getMessagesAfter}?chat_id=${currentChat.value.id}&after_id=${msgId}&limit=${PAGE_SIZE}`

            const activeChatId = currentChat.value?.id
            const response = await api.get(url)

            if (version !== selectionVersion || currentChat.value?.id !== activeChatId) {
                return 0
            }

            const newMessages = unwrapMessageList(response.data).map(normalizeMessage)

            const uniqueMessages = newMessages.filter(
                (msg) => !messages.value.some((existing) => existing.id === msg.id)
            )

            mergeMessages(uniqueMessages)
            if (trim && messages.value.length > MAX_MESSAGES) {
                messages.value =
                    direction === 'older'
                        ? messages.value.slice(0, MAX_MESSAGES)
                        : messages.value.slice(-MAX_MESSAGES)
                messagesLoaded.value = messages.value.length
            }

            if (direction === 'older') {
                hasMoreMessages.value = uniqueMessages.length === PAGE_SIZE
            } else {
                hasMoreNewMessages.value = uniqueMessages.length === PAGE_SIZE
            }

            return uniqueMessages.length
        } catch (e) {
            handleApiError(e, 'Загрузка истории сообщений')
        } finally {
            if (version === selectionVersion) isLoadingMessages.value = false
        }
    }

    const loadMessageContext = async (messageId, limit = 60) => {
        if (!currentChat.value?.id || !messageId) return []

        try {
            const activeChatId = currentChat.value?.id
            const response = await api.get(apiConfig.getMessageContext, {
                params: {
                    chat_id: currentChat.value.id,
                    message_id: messageId,
                    limit
                }
            })

            if (currentChat.value?.id !== activeChatId) {
                return []
            }

            const rawMessages = unwrapMessageList(response.data)
            const normalized = rawMessages.map(normalizeMessage)
            mergeMessages(normalized)
            return normalized
        } catch (error) {
            handleApiError(error, 'Загрузка контекста сообщения')
            return []
        }
    }

    const buildOutgoingMessage = (savedMessage, text, options = {}) => {
        const attachments = normalizeAttachments(savedMessage.attachments)
        const fallbackAttachments = Array.isArray(options.optimisticAttachments)
            ? options.optimisticAttachments
            : []
        const normalizedAttachments = attachments.length ? attachments : fallbackAttachments
        return {
            ...savedMessage,
            attachments: normalizedAttachments,
            media_url: normalizedAttachments[0]?.url || savedMessage.media_url || 'none',
            text,
            reply_to: options.replyTo ? buildMessageReference(options.replyTo) : null,
            forwarded_from: options.forwardedFrom
                ? buildMessageReference(options.forwardedFrom)
                : null,
            date: savedMessage.created_at
                ? savedMessage.created_at.replace(' ', 'T')
                : new Date().toISOString(),
            isSelected: false,
            direction: 'to',
            read: false,
            delivered: false,
            _pending: false
        }
    }

    const upsertSavedOutgoingMessage = (savedMessage, text, optimisticId = null, options = {}) => {
        if (!savedMessage || String(savedMessage.chat_id) !== String(currentChat.value?.id)) {
            return null
        }

        const normalized = buildOutgoingMessage(savedMessage, text, options)
        const existingIndex = messages.value.findIndex(
            (item) => String(item.id) === String(savedMessage.id)
        )
        const optimisticIndex = optimisticId
            ? messages.value.findIndex((item) => String(item.id) === String(optimisticId))
            : -1

        if (optimisticIndex !== -1) {
            messages.value[optimisticIndex] = normalized
            if (existingIndex !== -1 && existingIndex !== optimisticIndex) {
                messages.value.splice(existingIndex, 1)
            }
            return normalized
        }

        if (existingIndex !== -1) {
            messages.value[existingIndex] = {
                ...messages.value[existingIndex],
                ...normalized
            }
            return messages.value[existingIndex]
        }

        messages.value.push(normalized)
        return normalized
    }

    const sendMessageToApiAndEmit = async (chatId, text, mediaUrl = 'none', options = {}) => {
        const connectivityStore = useChatConnectivityStore()

        if (String(chatId).startsWith('draft_') || currentChat.value?.is_draft) {
            try {
                chatId = await promoteDraftChatIfNeeded(chatId)
            } catch (err) {
                return { success: false, message: err.message || 'Не удалось создать диалог' }
            }
        }

        const encrypted = encryptText(buildEncryptedMessageText(text, options))
        if (!encrypted) return null

        try {
            if (chatId) {
                connectivityStore.joinChatRoom(chatId)
            }

            const response = await api.post(apiConfig.sendMessage, {
                chat_id: chatId,
                sender_id: connectivityStore.getChatIdentityUserId(),
                encrypted_text: encrypted,
                type: 'text',
                media_url: mediaUrl,
                media_id: options.mediaId || null,
                media_ids: options.mediaIds || (options.mediaId ? [options.mediaId] : null)
            })

            const result = response.data
            const savedMessage = result?.data?.message || result?.message || null
            const replyTo = options.replyTo ? buildMessageReference(options.replyTo) : null
            const forwardedFrom = options.forwardedFrom
                ? buildMessageReference(options.forwardedFrom)
                : null

            upsertSavedOutgoingMessage(savedMessage, text, options.optimisticId, options)

            if (savedMessage) {
                const dateIso = savedMessage.created_at
                    ? savedMessage.created_at.replace(' ', 'T')
                    : new Date().toISOString()
                lastMessages.value[chatId] = {
                    ...savedMessage,
                    date: dateIso,
                    formattedDate: dateIso,
                    text,
                    reply_to: replyTo,
                    forwarded_from: forwardedFrom,
                    read: false,
                    delivered: false
                }
            }

            const msgs = messages.value.filter((m) => String(m.chat_id) === String(chatId))
            if (msgs.length) {
                const lastMsg = msgs.reduce((a, b) =>
                    new Date(a.created_at) > new Date(b.created_at) ? a : b
                )
                const dateIso = lastMsg.created_at ? lastMsg.created_at.replace(' ', 'T') : null
                const normalizedLastMessage = normalizeMessage(lastMsg)
                lastMessages.value[chatId] = {
                    ...normalizedLastMessage,
                    date: dateIso,
                    formattedDate: dateIso,
                    delivered:
                        (lastMsg.user_id || lastMsg.sender_id) ===
                        connectivityStore.getChatIdentityUserId()
                            ? Boolean(lastMsg.delivered || lastMsg.read)
                            : undefined
                }
            }

            if (messages.value.length > MAX_MESSAGES) {
                messages.value = messages.value.slice(-MAX_MESSAGES)
            }

            return result
        } catch (error) {
            schoolConsole.error('Ошибка отправки сообщения (POST api/v1/chats/messages):', {
                status: error.response?.status,
                data: error.response?.data,
                message: error.message
            })
            const errMsg =
                error.response?.data?.error?.message ||
                error.response?.data?.message ||
                error.message ||
                'Ошибка отправки сообщения'
            return {
                success: false,
                message: errMsg,
                status: error.response?.status,
                data: error.response?.data
            }
        }
    }

    const loadLastMessage = async (chatId) => {
        const connectivityStore = useChatConnectivityStore()
        if (!connectivityStore.getChatIdentityUserId()) return null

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
        const connectivityStore = useChatConnectivityStore()
        if (!connectivityStore.getChatIdentityUserId()) return null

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
        try {
            const response = await api.post(apiConfig.deleteMessages, {
                message_ids: messageIds,
                chat_id: chatId
            })

            if (isSuccessfulResponse(response)) {
                messages.value = messages.value.filter((msg) => !messageIds.includes(msg.id))
                await loadLastMessage(currentChat.value.id)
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

    const clearChatHistory = async () => {
        if (!currentChat.value) {
            return { success: false, message: 'Чат не выбран' }
        }
        try {
            const response = await api.post(apiConfig.clearChatHistory, {
                chat_id: currentChat.value.id
            })

            if (isSuccessfulResponse(response)) {
                messages.value = []
                messagesLoaded.value = 0
                lastMessages.value[currentChat.value.id] = null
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

    const deleteChat = async (chatId) => {
        try {
            const response = await api.post(apiConfig.deleteChat, {
                chat_id: chatId
            })

            if (isSuccessfulResponse(response)) {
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
        const version = selectionVersion
        try {
            const response = await api.post(apiConfig.markAsRead,
                { chat_id: chatId, message_ids: messageIds },
                { suppressErrorModal: true, skipUnauthorizedLogout: true, timeout: 10000 }
            )
            if (!isSuccessfulResponse(response) || version !== selectionVersion || currentChat.value?.id !== chatId) {
                return []
            }
            const confirmed = unwrapApiData(response)?.message_ids ?? []
            const ids = new Set(confirmed.map(Number))
            let markedCount = 0
            for (const message of messages.value) {
                if (ids.has(Number(message.id)) && message.direction === 'from' && !message.read_by_me) {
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
                await fetchChats()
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
            await fetchChats()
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
                id: realChatId,
                is_draft: false
            }
            delete currentChat.value.is_draft
        }

        const connectivityStore = useChatConnectivityStore()
        connectivityStore.joinChatRoom(realChatId)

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
        selectionVersion += 1
        polledChatId = null
        afterMessageId = null
        currentChat.value = null
        messages.value = []
        messagesLoaded.value = 0
        replyToMessage.value = null
        editingMessage.value = null
        forwardMessage.value = null
        isLoadingMessages.value = false
        hasMoreMessages.value = true
        hasMoreNewMessages.value = true

        const participantsStore = useChatParticipantsStore()
        participantsStore.companionId = null
    }

    const resetChatSession = () => {
        chatListVersion += 1
        resetChat()
    }

    const toggleSelection = (messageId) => {
        const id = Number(messageId)
        if (!Number.isFinite(id)) return
        const message = messages.value.find((msg) => Number(msg.id) === id)
        if (message) {
            message.isSelected = !message.isSelected
            message.selectionAnimationIndex = message.isSelected ? 0 : null
            if (getSelectedMessages.value.length < 2) {
                resetSelection()
            }
        }
    }

    const resetSelection = () => {
        messages.value.forEach((msg) => {
            msg.isSelected = false
            msg.selectionAnimationIndex = null
        })
    }

    const setDynamicRangeSelection = (startMessageId, endMessageId) => {
        const startId = Number(startMessageId)
        const endId = Number(endMessageId)
        if (!Number.isFinite(startId) || !Number.isFinite(endId)) return

        const startIndex = messages.value.findIndex((msg) => Number(msg.id) === startId)
        const endIndex = messages.value.findIndex((msg) => Number(msg.id) === endId)
        if (startIndex === -1 || endIndex === -1) return

        const from = Math.min(startIndex, endIndex)
        const to = Math.max(startIndex, endIndex)

        messages.value.forEach((msg, index) => {
            const isInRange = index >= from && index <= to
            msg.isSelected = isInRange
            msg.selectionAnimationIndex = isInRange ? Math.abs(index - startIndex) : null
        })

        if (getSelectedMessages.value.length < 2) {
            resetSelection()
        }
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

    const removeFailedMessage = (messageId) => {
        const idx = messages.value.findIndex((m) => m.id === messageId)
        if (idx !== -1) {
            messages.value.splice(idx, 1)
        }
    }

    // Realtime handlers from socket events
    const tryShowNativeNotification = ({ title, body, chatId, silent = false }) => {
        if (typeof window === 'undefined' || typeof Notification === 'undefined') return
        if (Notification.permission !== 'granted') return

        const notification = new Notification(title, {
            body,
            icon: '/favicon.svg',
            badge: '/favicon.svg',
            tag: `chat-${chatId || 'message'}`,
            silent: Boolean(silent),
            requireInteraction: true
        })

        notification.onclick = () => {
            try {
                window.focus()
            } catch (e) {
                void e
            }
        }
    }

    const acknowledgeIncomingDelivery = () => {}

    const handleIncomingNewMessage = (msg) => {
        const connectivityStore = useChatConnectivityStore()
        const senderId = msg.user_id || msg.sender_id
        const isMe = senderId === connectivityStore.getChatIdentityUserId()
        const normalizedMessage = normalizeMessage(msg)
        const previewText = normalizedMessage.text
        acknowledgeIncomingDelivery(msg, senderId, isMe)

        lastMessages.value[msg.chat_id] = normalizedMessage

        const chatInList = chats.value.find((c) => c.id === msg.chat_id)
        if (chatInList) {
            chatInList.last_message = normalizedMessage
            sortChats()
        }

        if (msg.chat_id === currentChat.value?.id) {
            const newMessage = { ...normalizedMessage, _pending: false }
            let existingIndex = messages.value.findIndex(
                (item) => String(item.id) === String(msg.id)
            )

            if (existingIndex === -1 && isMe) {
                existingIndex = messages.value.findIndex(
                    (item) =>
                        (item._pending || item._failed || String(item.id).startsWith('temp_')) &&
                        String(item.text).trim() === String(normalizedMessage.text).trim()
                )
            }

            if (existingIndex !== -1) {
                messages.value[existingIndex] = {
                    ...messages.value[existingIndex],
                    ...newMessage
                }
            } else {
                messages.value.push(newMessage)
            }

            if (messages.value.length > MAX_MESSAGES) {
                messages.value = messages.value.slice(-MAX_MESSAGES)
            }
        } else {
            if (!isMe) {
                if (chatInList) {
                    chatInList.unread_count = (chatInList.unread_count || 0) + 1
                }

                try {
                    const chatNotificationSettings = useChatNotificationSettingsStore()
                    if (!chatNotificationSettings.shouldShowNotification(msg.chat_id)) return

                    const toastStore = useToastStore()
                    const modalStore = useModalStore()
                    const chatName = chatInList?.name || 'Новое сообщение'
                    const preview =
                        previewText.length > 60 ? previewText.slice(0, 60) + '...' : previewText
                    const shouldPlaySound =
                        chatNotificationSettings.shouldPlaySound(msg.chat_id) &&
                        modalStore.isNotificationSoundEnabled === true

                    toastStore.addToast({
                        groupKey: `chat:${msg.chat_id}`,
                        message: `${chatName}: ${preview || 'Вложение'}`,
                        formatMessage: (count) => {
                            const extra = Math.max(0, count - 1)
                            const suffix = extra > 0 ? ` (+${extra})` : ''
                            return `${chatName}: ${preview || 'Вложение'}${suffix}`
                        },
                        duration: 2500
                    })

                    if (shouldPlaySound) {
                        modalStore.playNotificationSound()
                    }

                    tryShowNativeNotification({
                        title: chatName,
                        body: preview || 'Вложение',
                        chatId: msg.chat_id,
                        silent: true
                    })
                } catch (e) {
                    void e
                }
            }
        }
    }

    const handleIncomingLastMessageUpdated = (msg) => {
        if (!msg || !msg.chat_id) {
            if (msg?.chat_id) {
                lastMessages.value[msg.chat_id] = null
            }
            return
        }
        const updatedMessage = normalizeMessage(msg)
        lastMessages.value[msg.chat_id] = updatedMessage
    }

    const handleIncomingMessagesRead = (chat_id, message_ids) => {
        if (String(chat_id) === String(currentChat.value?.id)) {
            message_ids.forEach((id) => {
                const msg = messages.value.find((m) => String(m.id) === String(id))
                if (msg) {
                    msg.read = true
                    msg.delivered = true
                }
            })
        }
        const chatId = String(chat_id)
        const currentLast = lastMessages.value[chatId]
        if (currentLast && message_ids.some((id) => String(id) === String(currentLast.id))) {
            lastMessages.value[chatId] = {
                ...currentLast,
                read: true,
                delivered: true
            }
        }
    }

    const handleIncomingMessagesDelivered = (chat_id, message_ids) => {
        if (!Array.isArray(message_ids) || !message_ids.length) return

        if (String(chat_id) === String(currentChat.value?.id)) {
            message_ids.forEach((id) => {
                const msg = messages.value.find((m) => String(m.id) === String(id))
                if (msg && msg.direction === 'to' && !msg.read) {
                    msg.delivered = true
                }
            })
        }

        const chatId = String(chat_id)
        const currentLast = lastMessages.value[chatId]
        const includesLast =
            currentLast && message_ids.some((id) => String(id) === String(currentLast.id))
        if (includesLast && !currentLast.read) {
            lastMessages.value[chatId] = {
                ...currentLast,
                delivered: true
            }
        }
    }

    const handleIncomingMessagesDeleted = (deletedIds) => {
        const chatId = currentChat.value?.id
        if (!chatId) return
        messages.value = messages.value.filter((msg) => !deletedIds.includes(msg.id))

        const currentLast = lastMessages.value[chatId]
        if (currentLast && deletedIds.includes(currentLast.id)) {
            const msgs = messages.value.filter((m) => String(m.chat_id) === String(chatId))
            if (msgs.length) {
                const lastMsg = msgs.reduce((a, b) =>
                    new Date(a.created_at) > new Date(b.created_at) ? a : b
                )
                const normalizedLastMessage = normalizeMessage(lastMsg)
                lastMessages.value[chatId] = {
                    ...normalizedLastMessage,
                    date: lastMsg.created_at
                        ? lastMsg.created_at.replace(' ', 'T')
                        : new Date().toISOString()
                }
            } else {
                delete lastMessages.value[chatId]
            }
        }
    }

    const handleIncomingChatHistoryCleared = (chat_id, message_ids = []) => {
        const chatId = String(chat_id || '')
        if (!chatId) return

        if (String(currentChat.value?.id) === chatId) {
            messages.value = []
            messagesLoaded.value = 0
            hasMoreMessages.value = false
            hasMoreNewMessages.value = true
        } else if (Array.isArray(message_ids) && message_ids.length) {
            messages.value = messages.value.filter((msg) => !message_ids.includes(msg.id))
        }

        const chat = chats.value.find((item) => String(item.id) === chatId)
        if (chat) {
            chat.last_message = null
            chat.unread_count = 0
        }
        delete lastMessages.value[chatId]
    }

    const handleIncomingChatDeleted = (chat_id, for_user_id) => {
        const connectivityStore = useChatConnectivityStore()
        const chatId = String(chat_id || '')
        if (!chatId) return

        const myId = connectivityStore.getChatIdentityUserId()
        if (for_user_id && myId && Number(for_user_id) !== Number(myId)) return

        chats.value = chats.value.filter((chat) => String(chat.id) !== chatId)
        delete lastMessages.value[chatId]
        connectivityStore.joinedRooms.delete(chatId)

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
        attachmentSelectionState,
        unreadChatsCount,
        getSelectedMessages,
        fetchChats,
        pollCurrentChat,
        resetChatSession,
        sortChats,
        setCurrentChat,
        fetchMessagesFromServer,
        loadMessages,
        loadMessageContext,
        sendMessageToApiAndEmit,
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
        retrySendMessage,
        removeFailedMessage,
        decryptMessageContent,
        handleIncomingNewMessage,
        handleIncomingLastMessageUpdated,
        handleIncomingMessagesRead,
        handleIncomingMessagesDelivered,
        handleIncomingMessagesDeleted,
        handleIncomingChatHistoryCleared,
        handleIncomingChatDeleted
    }
})
