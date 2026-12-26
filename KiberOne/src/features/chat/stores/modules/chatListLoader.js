import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { handleApiError } from '@/features/chat/lib/chatErrors.js'
import { normalizeMessage } from '@/features/chat/lib/messagePayload.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'
import { useChatNotificationSettingsStore } from '../chatNotificationSettingsStore.js'
import { useChatParticipantsStore } from './participantsStore.js'
import { getChatIdentityUserId, setChatIdentityUserId } from './chatIdentityState.js'

export function useChatListLoader({ currentChat, chats, lastMessages, chatListRequest }) {
    const isLoadingChats = ref(false)
    const chatsError = ref(false)
    const sortChats = () => {
        chats.value.sort((a, b) => {
            const dateA = new Date(a.last_message?.created_at || 0)
            const dateB = new Date(b.last_message?.created_at || 0)
            return dateB - dateA
        })
    }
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
    const notifyIncomingChat = (chat, lastMessage, myId, notifyCurrentChat = false) => {
        if (!chat?.id || !lastMessage) return
        if (!notifyCurrentChat && String(chat.id) === String(currentChat.value?.id)) return

        const senderId = Number(lastMessage.user_id || lastMessage.sender_id || 0)
        if (senderId > 0 && myId > 0 && senderId === Number(myId)) return

        try {
            const chatNotificationSettings = useChatNotificationSettingsStore()
            if (!chatNotificationSettings.shouldShowNotification(chat.id)) return

            const normalized = normalizeMessage(lastMessage)
            const previewText = normalized.text || ''
            const preview = previewText.length > 60 ? `${previewText.slice(0, 60)}...` : previewText
            const chatName = chat.name || chat.title || 'Новое сообщение'
            const showPreview = useUiPreferencesStore().showNotificationPreviews
            const toastStore = useToastStore()
            const modalStore = useModalStore()
            const shouldPlaySound =
                chatNotificationSettings.shouldPlaySound(chat.id) &&
                modalStore.isNotificationSoundEnabled === true

            toastStore.addToast({
                groupKey: `chat:${chat.id}`,
                message: `${chatName}: ${preview || 'Вложение'}`,
                hiddenMessage: 'Новое сообщение',
                formatMessage: (count) => {
                    const extra = Math.max(0, count - 1)
                    const suffix = extra > 0 ? ` (+${extra})` : ''
                    return `${chatName}: ${preview || 'Вложение'}${suffix}`
                }
            })

            if (shouldPlaySound) {
                modalStore.playNotificationSound()
            }

            tryShowNativeNotification({
                title: showPreview ? chatName : 'Новое сообщение',
                body: showPreview ? (preview || 'Вложение') : 'Содержание скрыто',
                chatId: chat.id,
                silent: true
            })
        } catch (e) {
            void e
        }
    }
    const fetchChats = async (options = {}) => {
        const { useChatConnectivityStore } = await import('./connectivityStore')
        const connectivityStore = useChatConnectivityStore()
        const userId = connectivityStore.currentUser
        return chatListRequest.run(
            userId,
            (signal, isBackground) => loadChats(connectivityStore, userId, signal, isBackground, options.notifyCurrentChat),
            options
        )
    }
    const loadChats = async (connectivityStore, userId, signal, isBackground, notifyCurrentChat) => {
        isLoadingChats.value = true
        chatsError.value = false
        const latestAtStart = { ...lastMessages.value }
        const previousChats = new Map(chats.value.map((chat) => [String(chat.id), chat]))

        try {
            const response = await api.get(apiConfig.getChats, {
                params: { with_latest: 1 },
                signal,
                suppressErrorModal: isBackground(),
                ...(isBackground() ? { timeout: 10000 } : {})
            })
            if (signal?.aborted || connectivityStore.currentUser !== userId) return false
            const payload = unwrapApiData(response.data)
            const rawChats = Array.isArray(payload)
                ? payload
                : Array.isArray(payload?.chats)
                  ? payload.chats
                  : null
            if (!rawChats) return false
            const meIdFromResponse = Array.isArray(payload) ? payload[0]?.me_id : payload?.me_id
            if (meIdFromResponse) {
                connectivityStore.applyChatIdentityUserId(meIdFromResponse)
                setChatIdentityUserId(meIdFromResponse)
            }
            const myId = meIdFromResponse || getChatIdentityUserId()
            if (isBackground()) {
                rawChats.forEach((chat) => {
                    const previous = previousChats.get(String(chat.id))
                    if (!previous || !chat.last_message) return
                    const previousLastId = previous.last_message?.id
                    const nextLastId = chat.last_message?.id
                    const hasNewLastMessage =
                        nextLastId != null && String(previousLastId ?? '') !== String(nextLastId)
                    const hasMoreUnread =
                        Number(chat.unread_count || 0) > Number(previous.unread_count || 0)
                    if (hasNewLastMessage && hasMoreUnread) {
                        notifyIncomingChat(chat, chat.last_message, myId, notifyCurrentChat)
                    }
                })
            }
            const participants = useChatParticipantsStore()
            const presence = { ...participants.usersLastVisit }
            chats.value = rawChats.map((chat) => {
                if (String(chat.id) === String(currentChat.value?.id) && chat.permissions) {
                    currentChat.value.permissions = chat.permissions
                }
                if (chat.companion_id && chat.permissions?.show_online_status === false) {
                    delete presence[chat.companion_id]
                } else if (chat.companion_id && chat.companion_presence) {
                    presence[chat.companion_id] = chat.companion_presence
                }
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
            participants.usersLastVisit = presence
            return true
        } catch (error) {
            if (!signal.aborted) chatsError.value = true
            if (!isBackground() && !signal.aborted) {
                handleApiError(error, 'Загрузка списка чатов')
            }
            return false
        } finally {
            if (!signal.aborted) isLoadingChats.value = false
        }
    }

    return {
        isLoadingChats, chatsError,
        sortChats,
        fetchChats
    }
}
