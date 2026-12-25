import {
    getFileItemName,
    getFileItemRawUrl,
    normalizeFileItem,
    normalizeFileUrl,
    isAudioFileItem,
    isImageFileItem,
    isVideoFileItem
} from '@/shared/media/useFileItems.js'
import { formatFileSize, getFileExtension, getFileIconName } from '@/shared/media/fileHelpers.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'

const isPreviewFileNode = (node) => Boolean(node && node.type === 'file')

export const isPreviewImageFile = (node) => isPreviewFileNode(node) && isImageFileItem(node)

export const isPreviewVideoFile = (node) => isPreviewFileNode(node) && isVideoFileItem(node)

export const isPreviewAudioFile = (node) => isPreviewFileNode(node) && isAudioFileItem(node)

const TEXT_PREVIEW_EXTENSIONS = new Set([
    'txt', 'log', 'csv', 'tsv', 'md', 'json', 'xml', 'yaml', 'yml', 'ini',
    'conf', 'html', 'htm', 'css', 'js', 'ts', 'py', 'php', 'sql'
])

export const getDocumentPreviewType = (node) => {
    if (!isPreviewFileNode(node)) return null
    const mime = String(node.mime_type || node.mime || '').toLowerCase().split(';')[0].trim()
    const extension = getFileExtension(node.name || node.url)
    if (mime === 'application/pdf' || extension === 'pdf') return 'pdf'
    if (mime.startsWith('text/') || TEXT_PREVIEW_EXTENSIONS.has(extension)) return 'text'
    return null
}

export const getPreviewIconName = (node) => {
    if (!node) return 'file-txt'
    if (node.type === 'folder') return 'folder'
    return getFileIconName(node.name || node.url || node.download_url || node.media_url)
}

export const formatPreviewSize = (bytes = 0) => formatFileSize(bytes || 0)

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

const downloadFileByUrl = (url, name = 'file') => {
    const normalizedUrl = normalizeFileUrl(url)
    if (!normalizedUrl) {
        useToastStore().addToast({ message: 'Не удалось открыть файл для скачивания' })
        return false
    }

    const link = document.createElement('a')
    link.href = normalizedUrl
    link.download = name || 'file'
    link.target = '_blank'
    link.rel = 'noopener noreferrer'
    document.body.appendChild(link)
    link.click()
    link.remove()
    useToastStore().addToast({ message: 'Загрузка файла началась', groupKey: 'file-download' })
    return true
}

export const downloadFileItem = (file) =>
    downloadFileByUrl(getFileItemRawUrl(file), getFileItemName(file))

export const downloadPreviewNode = async (node, previewUrl = '') => {
    if (!node) return false
    const directUrl = node.download_url || node.url || previewUrl
    return directUrl ? downloadFileByUrl(directUrl, node.name || 'file') : false
}
