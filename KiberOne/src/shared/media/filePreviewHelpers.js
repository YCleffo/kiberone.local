import {
    FILE_PREVIEW_EXTENSIONS,
    getFileItemName,
    getFileItemRawUrl,
    normalizeFileItem,
    normalizeFileUrl,
    isAudioFileItem,
    isImageFileItem,
    isVideoFileItem
} from '@/shared/media/useFileItems.js'
import { formatFileSize, getFileIconName } from '@/shared/media/fileHelpers.js'

const isPreviewFileNode = (node) => Boolean(node && node.type === 'file')

export const BLOB_PREVIEW_EXTENSIONS = new Set([
    ...FILE_PREVIEW_EXTENSIONS.image,
    ...FILE_PREVIEW_EXTENSIONS.video,
    ...FILE_PREVIEW_EXTENSIONS.audio,
    'pdf'
])

export const isPreviewImageFile = (node) => isPreviewFileNode(node) && isImageFileItem(node)

export const isPreviewVideoFile = (node) => isPreviewFileNode(node) && isVideoFileItem(node)

export const isPreviewAudioFile = (node) => isPreviewFileNode(node) && isAudioFileItem(node)

export const getPreviewIconName = (node) => {
    if (!node) return 'file-txt'
    if (node.type === 'folder') return 'folder'
    return getFileIconName(node.name || node.url || node.download_url || node.media_url)
}

export const formatPreviewSize = (bytes = 0) => formatFileSize(bytes || 0)

export const needsBlobPreviewUrl = (node) => {
    if (!isPreviewFileNode(node)) return false
    const ext = String(node.name || '')
        .split('.')
        .pop()
        .toLowerCase()
    return BLOB_PREVIEW_EXTENSIONS.has(ext)
}

export const buildPreviewFileNode = (file, options = {}) => {
    const item = normalizeFileItem(file, 0, options) || {}
    const extra = options.extra || {}

    return {
        id: item.id || null,
        type: 'file',
        source: options.source || 'chat',
        name: item.name || 'Файл',
        url: item.url || '',
        download_url: item.download_url || item.url || '',
        mime_type: item.mime_type || item.mime || '',
        size_bytes: Number(item.size_bytes || item.size || 0),
        ...extra
    }
}

export const downloadFileByUrl = (url, name = 'file') => {
    const normalizedUrl = normalizeFileUrl(url)
    if (!normalizedUrl) return false

    const link = document.createElement('a')
    link.href = normalizedUrl
    link.download = name || 'file'
    link.target = '_blank'
    link.rel = 'noopener noreferrer'
    document.body.appendChild(link)
    link.click()
    link.remove()
    return true
}

export const downloadFileItem = (file) =>
    downloadFileByUrl(getFileItemRawUrl(file), getFileItemName(file))

export const downloadPreviewNode = async (node, previewUrl = '') => {
    if (!node) return false
    const directUrl = node.download_url || node.url || previewUrl
    return directUrl ? downloadFileByUrl(directUrl, node.name || 'file') : false
}
