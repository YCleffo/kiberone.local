import { computed, unref } from 'vue'
import {
    formatFileSize,
    getFileExtension,
    getFileIconName,
    getMediaFileName,
    normalizeMediaUrl
} from '@/shared/media/fileHelpers.js'

const FILE_PREVIEW_EXTENSIONS = {
    image: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp'],
    video: ['mp4', 'webm', 'ogg', 'mov', 'avi', 'flv', 'mpeg'],
    audio: ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'wma', 'mid']
}

export const getMediaOrientation = (width, height) => {
    const widthVal = Number(width || 0)
    const heightVal = Number(height || 0)
    if (!widthVal || !heightVal) return 'square'

    const ratio = widthVal / heightVal
    if (ratio >= 1.18) return 'landscape'
    if (ratio <= 0.82) return 'portrait'
    return 'square'
}

export const getFileItemRawUrl = (file) =>
    file?.url || file?.download_url || file?.media_url || file?.preview || ''

export const normalizeFileUrl = (url) => normalizeMediaUrl(url)

export const getFileItemName = (file, fallbackIndex = 0) => {
    const url = getFileItemRawUrl(file)
    return (
        file?.name ||
        file?.original_name ||
        file?.file_name ||
        getMediaFileName(url) ||
        `Файл ${fallbackIndex + 1}`
    )
}

const getFileItemId = (file, fallbackIndex = 0) => {
    const url = getFileItemRawUrl(file)
    return String(
        file?.id ||
            file?.media_id ||
            file?.asset_id ||
            `${getFileItemName(file, fallbackIndex)}-${url}-${fallbackIndex}`
    )
}

const getFileItemExtension = (file) =>
    getFileExtension(getFileItemName(file) || getFileItemRawUrl(file))

export const getFileItemExtensionLabel = (file) =>
    (getFileItemExtension(file) || 'file').slice(0, 5).toUpperCase()

export const getFileItemIcon = (file) =>
    file?.icon || getFileIconName(getFileItemName(file) || getFileItemRawUrl(file))

const getFileItemSize = (file) =>
    Number(file?.size || file?.size_bytes || file?.file?.size || 0)

export const formatFileItemSize = (file) => {
    const size = getFileItemSize(file)
    return size > 0 ? formatFileSize(size) : ''
}

const hasMimePrefix = (file, prefix) =>
    String(file?.mime || file?.mime_type || file?.file?.type || '')
        .toLowerCase()
        .startsWith(prefix)

const hasPreviewExtension = (file, extensions) => extensions.includes(getFileItemExtension(file))

export const isImageFileItem = (file) =>
    hasMimePrefix(file, 'image/') || hasPreviewExtension(file, FILE_PREVIEW_EXTENSIONS.image)

export const isVoiceFileItem = (file) =>
    file?.type === 'voice' ||
    /^голосовое сообщение\.[a-z0-9]+$/i.test(getFileItemName(file)) ||
    ((hasMimePrefix(file, 'audio/') || hasPreviewExtension(file, FILE_PREVIEW_EXTENSIONS.audio)) &&
        getFileItemName(file).toLowerCase().includes('голосовое'))

export const isAudioFileItem = (file) =>
    isVoiceFileItem(file) || file?.type === 'audio' || hasMimePrefix(file, 'audio/') ||
    (!hasMimePrefix(file, 'video/') && hasPreviewExtension(file, FILE_PREVIEW_EXTENSIONS.audio))

export const isVideoFileItem = (file) =>
    !isAudioFileItem(file) && (hasMimePrefix(file, 'video/') || hasPreviewExtension(file, FILE_PREVIEW_EXTENSIONS.video))

export const isVisualFileItem = (file) => isImageFileItem(file) || isVideoFileItem(file)

const resolveSource = (source) => {
    if (typeof source === 'function') return source()
    return unref(source)
}

const getNameOverride = (nameOverrides, id) => {
    const resolved = unref(nameOverrides)
    return resolved && typeof resolved === 'object' ? resolved[id] : ''
}

export const normalizeFileItem = (raw, fallbackIndex = 0, options = {}) => {
    if (!raw) return null

    const rawUrl = getFileItemRawUrl(raw)
    if (options.requireUrl && (!rawUrl || rawUrl === 'none')) return null

    const id = getFileItemId(raw, fallbackIndex)
    const name = getNameOverride(options.nameOverrides, id) || getFileItemName(raw, fallbackIndex)
    const url = options.normalizeUrl === false ? rawUrl : normalizeFileUrl(rawUrl)
    const extension = getFileExtension(name || rawUrl)
    const size = getFileItemSize(raw)
    const widthVal = raw.width || raw.image_width || raw.video_width || null
    const heightVal = raw.height || raw.image_height || raw.video_height || null
    const mime = raw.mime || raw.mime_type || raw.type || raw.file?.type || ''
    const normalized = {
        ...raw,
        id,
        url,
        rawUrl,
        name,
        original_name: raw.original_name || name,
        file_name: raw.file_name || name,
        mime,
        mime_type: raw.mime_type || mime,
        extension,
        size,
        size_bytes: raw.size_bytes || size,
        icon: getFileIconName(name || rawUrl),
        width: widthVal,
        height: heightVal,
        orientation: raw.orientation || getMediaOrientation(widthVal, heightVal),
        status: raw.status || null,
        progress: raw.progress ?? null
    }

    return {
        ...normalized,
        isImage: isImageFileItem(normalized),
        isVideo: isVideoFileItem(normalized),
        isAudio: isAudioFileItem(normalized),
        isVisual: isVisualFileItem(normalized)
    }
}

const normalizeFileItems = (files, options = {}) =>
    (Array.isArray(files) ? files : [])
        .map((file, index) => normalizeFileItem(file, index, options))
        .filter(Boolean)

export const getMessageFileItems = (message, options = {}) => {
    if (!message) return []

    const limit = Number(options.limit || 10)
    const normalized = normalizeFileItems(message.attachments, { ...options, requireUrl: true })

    if (normalized.length) return normalized.slice(0, limit)

    if (message.media_url && message.media_url !== 'none') {
        const fallback = normalizeFileItem(
            {
                url: message.media_url,
                name: getMediaFileName(message.media_url)
            },
            0,
            { ...options, requireUrl: true }
        )

        return fallback ? [fallback] : []
    }

    return []
}

export function useFileItems(source, options = {}) {
    const fileItems = computed(() => normalizeFileItems(resolveSource(source), options))

    return {
        fileItems,
        normalizeFileItem,
        normalizeFileItems,
        getMessageFileItems,
        getFileItemName,
        getFileItemExtensionLabel,
        getFileItemIcon,
        getFileItemSize,
        formatFileItemSize,
        isImageFileItem,
        isVideoFileItem,
        isAudioFileItem,
        isVisualFileItem
    }
}
