import { toValidDate } from '@/shared/lib/dateHelpers.js'
import { decryptText } from '@/features/chat/lib/crypto.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { getChatIdentityUserId } from '@/features/chat/stores/modules/chatIdentityState.js'
import {
    getMessageFileItems, getFileItemName, isVoiceFileItem, isAudioFileItem,
    isImageFileItem, isVideoFileItem
} from '@/shared/media/useFileItems.js'
import { parseMediaTrackName } from '@/shared/media/mediaHelpers.js'

const MESSAGE_PAYLOAD_KIND = 'kiberone.chat.message.v1'

const referenceAuthorId = (message) => message.author_id || message.user_id || message.sender_id ||
    (message.direction === 'to' ? getChatIdentityUserId() : null)

export function getMessageReferenceAuthor(message = {}, chat, ownerDirection, participants = []) {
    const authorId = referenceAuthorId(message)
    if (message.direction === 'to' || (authorId && Number(authorId) === Number(getChatIdentityUserId()))) return 'Вы'
    const name = [message.sender_name, message.user?.name, message.author].find(
        (value) => value && value !== 'Вы' && value !== 'Участник'
    )
    if (name) return name
    const participant = authorId && participants?.find((item) => Number(item.id) === Number(authorId))
    const participantName = participant && (participant.name || [participant.first_name, participant.last_name].filter(Boolean).join(' '))
    if (participantName) return participantName
    if (!authorId && message.author === 'Вы' && ownerDirection !== 'from') return 'Вы'
    if (chat?.type === 'dialog' && (!message.chat_id || Number(message.chat_id) === Number(chat.id))) {
        return chat.name || 'Собеседник'
    }
    return 'Участник'
}

function fileKind(file) {
    if (isVoiceFileItem(file)) return 'voice'
    if (isAudioFileItem(file)) return 'audio'
    if (isImageFileItem(file)) return 'image'
    if (isVideoFileItem(file)) return 'video'
    return 'file'
}

function referenceMedia(message) {
    if (message.media_summary) return message.media_summary
    const files = getMessageFileItems(message)
    if (!files.length) return null
    const kinds = new Set(files.map(fileKind))
    const kind = kinds.size === 1 ? fileKind(files[0]) : 'mixed'
    return { kind, count: files.length, name: files.length === 1 ? getFileItemName(files[0]) : '' }
}

const referenceLabels = {
    voice: 'Голосовое сообщение', audio: 'Музыка', image: 'Фото', video: 'Видео',
    file: 'Файл', mixed: 'Вложения'
}

const referenceIcons = {
    voice: 'call-mic', audio: 'attach-audio', image: 'attach-image', video: 'attach-video',
    file: 'attach-doc', mixed: 'paperclip'
}

export function describeMessageReference(message = {}) {
    const media = referenceMedia(message)
    const text = String(message.text || '').trim()
    if (!media) return { text: text || 'Сообщение', icon: '' }
    const label = referenceLabels[media.kind] || 'Вложение'
    let preview = label
    if (media.count > 1) preview = `${label} · ${media.count}`
    else if (media.kind === 'audio' && media.name) {
        const track = parseMediaTrackName(media.name)
        preview = track.artist === 'Неизвестный исполнитель' ? track.title : `${track.artist} — ${track.title}`
    } else if (media.kind === 'file' && media.name) preview = media.name
    return { text: text || preview, icon: referenceIcons[media.kind] || 'paperclip' }
}

export const buildMessageReference = (message = {}) => ({
    id: message.id || null,
    chat_id: message.chat_id || null,
    author_id: referenceAuthorId(message),
    author: message.sender_name || message.user?.name || message.author || getMessageReferenceAuthor(message),
    text: String(message.text || '').trim(),
    media_url: message.media_url || 'none',
    media_summary: referenceMedia(message),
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
