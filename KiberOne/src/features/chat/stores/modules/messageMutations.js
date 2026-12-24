import api from '@/shared/lib/http/axios.js'
import { isSuccessfulResponse, getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { encryptText } from '@/features/chat/lib/crypto.js'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import {
    buildMessageReference,
    buildEncryptedMessageText,
    normalizeAttachments,
    normalizeMessage
} from '@/features/chat/lib/messagePayload.js'
import { getChatIdentityUserId } from './chatIdentityState.js'

export function useMessageMutations({
    currentChat,
    messages,
    editingMessage,
    chats,
    lastMessages,
    hasMoreNewMessages,
    parkedMessages,
    trimLatestWindow,
    promoteDraftChatIfNeeded
}) {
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

        if (optimisticId) parkedMessages.delete(String(optimisticId))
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

        if (hasMoreNewMessages.value) return null
        messages.value.push(normalized)
        return normalized
    }

    const sendMessageToApiAndEmit = async (chatId, text, mediaUrl = 'none', options = {}) => {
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
            const response = await api.post(apiConfig.sendMessage, {
                chat_id: chatId,
                client_message_id: options.optimisticId || globalThis.crypto?.randomUUID?.() || `msg_${Date.now()}_${Math.random().toString(36).slice(2)}`,
                sender_id: getChatIdentityUserId(),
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

            if (savedMessage && Number(savedMessage.id) >= Number(lastMessages.value[chatId]?.id || 0)) {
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

            const visible = messages.value.filter((message) =>
                String(message.chat_id) === String(chatId) && Number.isSafeInteger(Number(message.id))
            )
            const lastMsg = visible.reduce((latest, message) => !latest ||
                Number(message.id) > Number(latest.id) ? message : latest, null)
            if (lastMsg && Number(lastMsg.id) >= Number(lastMessages.value[chatId]?.id || 0)) {
                const dateIso = lastMsg.created_at ? lastMsg.created_at.replace(' ', 'T') : null
                const normalizedLastMessage = normalizeMessage(lastMsg)
                lastMessages.value[chatId] = {
                    ...normalizedLastMessage,
                    date: dateIso,
                    formattedDate: dateIso,
                    delivered:
                        (lastMsg.user_id || lastMsg.sender_id) === getChatIdentityUserId()
                            ? Boolean(lastMsg.delivered || lastMsg.read)
                            : undefined
                }
            }

            if (String(currentChat.value?.id) === String(chatId)) trimLatestWindow()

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

    const updateMessageApiAndEmit = async (messageId, text) => {
        if (!messageId) {
            return { success: false, message: 'Не указано сообщение для редактирования' }
        }
        const cleanText = String(text ?? '').trim()
        if (!cleanText) {
            return { success: false, message: 'Текст сообщения не может быть пустым' }
        }
        const encrypted = encryptText(buildEncryptedMessageText(cleanText))
        try {
            const response = await api.patch(apiConfig.updateMessage(messageId), {
                encrypted_text: encrypted,
                text: cleanText,
                content: cleanText
            })
            if (!isSuccessfulResponse(response) || response?.data?.success === false) {
                return {
                    success: false,
                    message: getApiErrorMessage(response, 'Не удалось обновить сообщение')
                }
            }

            const result = response.data
            const savedMessage = result?.data?.message || result?.message || null
            const index = messages.value.findIndex(
                (message) => String(message.id) === String(messageId)
            )
            if (index !== -1) {
                const current = messages.value[index]
                const normalizedSaved = savedMessage
                    ? normalizeMessage({ ...current, ...savedMessage })
                    : null
                const serverAttachments = normalizeAttachments(savedMessage?.attachments)
                messages.value[index] = {
                    ...current,
                    ...(normalizedSaved || {}),
                    id: current.id,
                    text: cleanText,
                    encrypted_text: encrypted,
                    attachments:
                        Array.isArray(current.attachments) && current.attachments.length
                            ? current.attachments
                            : serverAttachments,
                    media_url:
                        current.media_url && current.media_url !== 'none'
                            ? current.media_url
                            : normalizedSaved?.media_url || 'none'
                }
            }

            Object.entries(lastMessages.value || {}).forEach(([chatId, last]) => {
                if (last && String(last.id) === String(messageId)) {
                    lastMessages.value[chatId] = {
                        ...last,
                        text: cleanText,
                        encrypted_text: encrypted
                    }
                }
            })
            chats.value.forEach((chat) => {
                if (chat?.last_message && String(chat.last_message.id) === String(messageId)) {
                    chat.last_message = {
                        ...chat.last_message,
                        text: cleanText,
                        encrypted_text: encrypted
                    }
                }
            })

            editingMessage.value = null

            return {
                success: true,
                message: 'Сообщение обновлено',
                data: savedMessage || { id: messageId, text: cleanText }
            }
        } catch (error) {
            return {
                success: false,
                message: getApiErrorMessage(error, 'Не удалось обновить сообщение')
            }
        }
    }

    return {
        sendMessageToApiAndEmit,
        updateMessageApiAndEmit
    }
}
