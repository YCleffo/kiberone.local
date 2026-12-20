import { uploadChatAttachment } from '@/features/chat/services/chatApi.js'
import { computed } from 'vue'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { normalizeMediaUrl } from '@/shared/media/fileHelpers.js'

// Subcomponents

export function useChatAttachmentUpload({ currentChat, attachments }) {
    const MAX_ATTACHMENTS = 50
    const MEDIA_GROUP_LIMIT = 10
    const MAX_FILE_SIZE_MB = 500

    const uploadingAttachments = computed(() =>
        attachments.value.filter((a) => a.status === 'uploading')
    )
    const isUploading = computed(() => uploadingAttachments.value.length > 0)
    const uploadProgress = computed(() => {
        if (!uploadingAttachments.value.length) return 0
        const totalProgress = uploadingAttachments.value.reduce(
            (acc, item) => acc + (item.progress || 0),
            0
        )
        return Math.round(totalProgress / uploadingAttachments.value.length)
    })
    const uploadingFileName = computed(() => uploadingAttachments.value[0]?.name || '')

    const normalizeUploadedMediaUrl = (url) => normalizeMediaUrl(url)

    const normalizeUploadProgress = (progressEvent) => {
        if (!progressEvent?.total) return null
        const percent = Math.round((progressEvent.loaded * 100) / progressEvent.total)
        return Math.min(98, Math.max(1, percent))
    }

    const startUploadProgressFallback = (target) => {
        target.progress = Math.max(Number(target.progress || 0), 3)

        const timer = window.setInterval(() => {
            if (target.status !== 'uploading') {
                window.clearInterval(timer)
                return
            }

            const current = Number(target.progress || 0)
            if (current < 90) {
                target.progress = Math.min(90, current + (current < 30 ? 7 : current < 60 ? 4 : 2))
            }
        }, 500)

        return () => window.clearInterval(timer)
    }

    const applyUploadProgress = (target, progressEvent) => {
        const progress = normalizeUploadProgress(progressEvent)
        if (progress !== null) {
            target.progress = progress
            return
        }

        target.progress = Math.max(Number(target.progress || 0), 10)
    }

    const applyUploadSuccess = (target, payload) => {
        if (!target) return
        const mediaUrl = normalizeUploadedMediaUrl(payload.url)
        const mediaId = payload.media_id || payload.asset_id || null
        target.progress = 100
        target.status = 'success'
        target.mediaUrl = mediaUrl
        target.mediaId = mediaId
        target.url = mediaUrl || target.url || target.preview || ''
        target.media_id = mediaId
        target.id = mediaId || target.id
        target.mime = payload.mime || target.mime || target.file?.type || ''
        target.size = payload.size || target.size || target.file?.size || 0
    }

    const applyUploadError = (target) => {
        if (!target) return
        target.status = 'error'
        target.progress = Number(target.progress || 0)
    }

    const uploadAttachmentToServer = async (
        attachment,
        progressTargets = [],
        explicitChatId = null
    ) => {
        const chatId = explicitChatId || currentChat.value?.id
        if (!chatId) {
            throw new Error('Чат не выбран')
        }
        if (!attachment?.file) {
            throw new Error('Файл недоступен')
        }

        const targets = [attachment, ...progressTargets].filter(Boolean)
        targets.forEach((target) => {
            target.status = 'uploading'
            target.progress = Math.max(Number(target.progress || 0), 3)
        })

        const formData = new FormData()
        formData.append('file', attachment.file)
        formData.append('chat_id', chatId)

        const stopProgressFallbacks = targets.map((target) => startUploadProgressFallback(target))

        try {
            const response = await uploadChatAttachment(formData, {
                headers: { 'Content-Type': 'multipart/form-data' },
                timeout: 0,
                onUploadProgress: (progressEvent) => {
                    targets.forEach((target) => applyUploadProgress(target, progressEvent))
                }
            })

            if (!response.data || !response.data.success) {
                throw new Error(
                    response.data?.error?.message ||
                        response.data?.message ||
                        'Ошибка загрузки файла'
                )
            }

            const payload = unwrapApiData(response)
            targets.forEach((target) => applyUploadSuccess(target, payload))
            return payload
        } catch (error) {
            targets.forEach(applyUploadError)
            throw error
        } finally {
            stopProgressFallbacks.forEach((stop) => stop?.())
        }
    }

    const getMediaOrientation = (width, height) => {
        const w = Number(width || 0)
        const h = Number(height || 0)
        if (!w || !h) return 'square'

        const ratio = w / h
        if (ratio >= 1.18) return 'landscape'
        if (ratio <= 0.82) return 'portrait'
        return 'square'
    }

    const readImageMeta = (url) =>
        new Promise((resolve) => {
            const img = new Image()
            img.onload = () =>
                resolve({
                    width: img.naturalWidth || 0,
                    height: img.naturalHeight || 0,
                    orientation: getMediaOrientation(img.naturalWidth, img.naturalHeight)
                })
            img.onerror = () => resolve({ width: 0, height: 0, orientation: 'square' })
            img.src = url
        })

    const readVideoMeta = (url) =>
        new Promise((resolve) => {
            const video = document.createElement('video')
            video.preload = 'metadata'
            video.muted = true
            video.onloadedmetadata = () => {
                resolve({
                    width: video.videoWidth || 0,
                    height: video.videoHeight || 0,
                    duration: Number.isFinite(video.duration) ? video.duration : 0,
                    orientation: getMediaOrientation(video.videoWidth, video.videoHeight)
                })
            }
            video.onerror = () =>
                resolve({ width: 0, height: 0, duration: 0, orientation: 'square' })
            video.src = url
        })

    const enrichAttachmentMeta = async (attachment) => {
        if (!attachment?.preview) return

        const meta =
            attachment.type === 'image'
                ? await readImageMeta(attachment.preview)
                : attachment.type === 'video'
                  ? await readVideoMeta(attachment.preview)
                  : null

        if (meta) {
            attachment.width = meta.width
            attachment.height = meta.height
            attachment.duration = meta.duration || 0
            attachment.orientation = meta.orientation
        }
    }

    const chunkArray = (items, size) => {
        const chunks = []
        for (let i = 0; i < items.length; i += size) {
            chunks.push(items.slice(i, i + size))
        }
        return chunks
    }

    const buildOptimisticAttachment = (attachment) => ({
        id: attachment.mediaId || attachment.id,
        media_id: attachment.mediaId || null,
        url: attachment.mediaUrl || attachment.preview || '',
        name: attachment.name,
        original_name: attachment.name,
        mime: attachment.file?.type || '',
        size: attachment.file?.size || 0,
        type: attachment.type,
        width: attachment.width || null,
        height: attachment.height || null,
        duration: attachment.duration || 0,
        orientation:
            attachment.orientation || getMediaOrientation(attachment.width, attachment.height),
        status: attachment.mediaId ? 'success' : 'uploading',
        progress: attachment.mediaId ? 100 : Math.max(Number(attachment.progress || 0), 3),
        file: attachment.file || null,
        preview: attachment.preview || '',
        mediaUrl: attachment.mediaUrl || attachment.preview || '',
        mediaId: attachment.mediaId || null
    })

    return {
        MAX_ATTACHMENTS,
        MEDIA_GROUP_LIMIT,
        MAX_FILE_SIZE_MB,
        isUploading,
        uploadProgress,
        uploadingFileName,
        normalizeUploadedMediaUrl,
        uploadAttachmentToServer,
        enrichAttachmentMeta,
        chunkArray,
        buildOptimisticAttachment
    }
}
