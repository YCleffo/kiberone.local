import { toValidDate } from '@/shared/lib/dateHelpers.js'
import { decryptText } from '@/features/chat/lib/crypto.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { getChatIdentityUserId } from '@/features/chat/stores/modules/chatIdentityState.js'

const MESSAGE_PAYLOAD_KIND = 'kiberone.chat.message.v1'

const getMessageAuthorLabel = (message = {}) => {
    if (message.author) return message.author
    if (message.user?.name) return message.user.name
    if (message.direction === 'to' || message.user_id === getChatIdentityUserId()) return 'Вы'
    return 'Участник'
}

export const buildMessageReference = (message = {}) => ({
    id: message.id || null,
    chat_id: message.chat_id || null,
    author: getMessageAuthorLabel(message),
    text: String(message.text || '').trim(),
    media_url: message.media_url || 'none',
    created_at: message.created_at || message.date || null
})

export const buildEncryptedMessageText = (text, options = {}) => {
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

export const decryptMessageContent = (messageOrEncryptedText) => {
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

export const normalizeAttachments = (attachments) =>
    Array.isArray(attachments)
        ? attachments.filter((attachment) => attachment && attachment.url)
        : []

export const normalizeMessage = (msg) => {
    const senderId = msg.user_id || msg.sender_id
    const content = decryptMessageContent(msg)
    const attachments = normalizeAttachments(msg.attachments)
    const mediaUrl = attachments[0]?.url || msg.media_url || 'none'
    const isMe = senderId === getChatIdentityUserId()
    const createdAt = toValidDate(msg.created_at)?.toISOString() || null
    return {
        ...msg,
        attachments,
        media_url: mediaUrl,
        created_at: createdAt,
        date: createdAt,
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

export const unwrapMessageList = (payload, fallback = []) => {
    const data = unwrapApiData(payload)
    if (Array.isArray(data)) return data
    if (Array.isArray(data?.messages)) return data.messages
    return fallback
}
