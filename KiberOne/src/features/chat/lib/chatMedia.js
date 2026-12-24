import {
    getMessageFileItems, isImageFileItem, isVideoFileItem, isAudioFileItem, isVoiceFileItem
} from '@/shared/media/useFileItems.js'

export const CHAT_MEDIA_TABS = [
    { value: 'all', label: 'Все' },
    { value: 'image', label: 'Фото' },
    { value: 'video', label: 'Видео' },
    { value: 'audio', label: 'Музыка' },
    { value: 'voice', label: 'ГС' },
    { value: 'file', label: 'Файлы' }
]

export function classifyChatFile(file) {
    if (isVoiceFileItem(file)) return 'voice'
    if (isAudioFileItem(file)) return 'audio'
    if (isImageFileItem(file)) return 'image'
    if (isVideoFileItem(file)) return 'video'
    return 'file'
}

export function collectChatMedia(messages) {
    return messages.flatMap((message) => getMessageFileItems(message).map((file, index) => ({
        ...file,
        key: `${message.id}:${index}`,
        kind: classifyChatFile(file),
        messageId: message.id,
        sentAt: message.created_at || message.date || '',
        senderName: message.sender_name || message.author || message.user?.name || ''
    })))
}
