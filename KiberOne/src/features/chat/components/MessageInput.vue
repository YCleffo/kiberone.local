<script setup>
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData, getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { normalizeMediaUrl } from '@/shared/media/fileHelpers.js'

// Subcomponents
import AttachedFilesList from '@/shared/media/AttachedFilesList.vue'
import CropImageModal from '@/features/profile/components/CropImageModal.vue'
import FileUploadStatus from '@/shared/ui/feedback/status/FileUploadStatus.vue'
import AttachmentMenu from './AttachmentMenu.vue'
import MessageEditor from './MessageEditor.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import EmojiPickerWrapper from '@/features/chat/components/EmojiPickerWrapper.vue'
import VoiceMessageRecorder from './VoiceMessageRecorder.vue'

const props = defineProps({
    replyTo: Object
})

const emit = defineEmits(['send', 'layout-change'])

const router = useRouter()
const { width } = useWindowSize()
const isMobileTrue = computed(() => width.value <= 1040)

const chatStore = useChatStore()
const errorModalStore = useErrorModalStore()

const editingMessage = computed(() => chatStore.editingMessage)
const currentChat = computed(() => chatStore.currentChat)

const message = ref('')
const showPicker = ref(false)
const showAttachmentMenu = ref(false)
const attachments = ref([])
const voiceRecorderRef = ref(null)
const isRecordingVoice = computed(() => chatStore.isRecordingVoice)

const hideAttachmentTimeout = ref(null)

const editorRef = ref(null)
const emojiPickerRef = ref(null)
const hidePickerTimeout = ref(null)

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
        const response = await api.post(apiConfig.uploadChatMessageFile, formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
            timeout: 0,
            onUploadProgress: (progressEvent) => {
                targets.forEach((target) => applyUploadProgress(target, progressEvent))
            }
        })

        if (!response.data || !response.data.success) {
            throw new Error(
                response.data?.error?.message || response.data?.message || 'Ошибка загрузки файла'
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
        video.onerror = () => resolve({ width: 0, height: 0, duration: 0, orientation: 'square' })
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
    orientation: attachment.orientation || getMediaOrientation(attachment.width, attachment.height),
    status: attachment.mediaId ? 'success' : 'uploading',
    progress: attachment.mediaId ? 100 : Math.max(Number(attachment.progress || 0), 3),
    file: attachment.file || null,
    preview: attachment.preview || '',
    mediaUrl: attachment.mediaUrl || attachment.preview || '',
    mediaId: attachment.mediaId || null
})

const toggleAttachment = (e) => {
    e.stopPropagation()
    if (isMobileTrue.value) {
        showAttachmentMenu.value = !showAttachmentMenu.value
        showPicker.value = false
    }
}

const detectFileType = (file, forcedType = null) => {
    if (forcedType) return forcedType
    if (file.type.startsWith('image/')) return 'image'
    if (file.type.startsWith('video/')) return 'video'
    if (file.type.startsWith('audio/')) return 'audio'
    return 'document'
}

const queueAndUploadFiles = async (files, forcedType = null) => {
    if (!files || files.length === 0) return
    if (chatStore.editingMessage) {
        errorModalStore.openErrorModal('Нельзя прикреплять файлы при редактировании сообщения')
        return
    }
    const chatId = currentChat.value?.id
    if (!chatId) {
        errorModalStore.openErrorModal('Чат не выбран')
        return
    }

    for (const file of Array.from(files)) {
        if (attachments.value.length >= MAX_ATTACHMENTS) {
            errorModalStore.openErrorModal(`Можно прикрепить не более ${MAX_ATTACHMENTS} файлов`)
            break
        }

        const fileSizeMB = file.size / (1024 * 1024)
        if (fileSizeMB > MAX_FILE_SIZE_MB) {
            errorModalStore.openErrorModal(`Файл "${file.name}" превышает ${MAX_FILE_SIZE_MB} МБ`)
            continue
        }

        const type = detectFileType(file, forcedType)
        const preview =
            type === 'image' || type === 'video' || type === 'audio'
                ? URL.createObjectURL(file)
                : null

        const attachmentId = Date.now() + Math.random()
        const attachmentItem = {
            id: attachmentId,
            file,
            type,
            name: file.name,
            preview,
            progress: 0,
            status: 'queued',
            mediaUrl: null,
            mediaId: null,
            width: null,
            height: null,
            duration: 0,
            orientation: 'square'
        }
        attachments.value.push(attachmentItem)
        void enrichAttachmentMeta(attachmentItem)
    }
}

const handleVoiceRecorded = async (file) => {
    if (!file) return
    await queueAndUploadFiles([file], 'audio')
    await sendMessage()
}

const handleSendButtonClick = async () => {
    if (isRecordingVoice.value && voiceRecorderRef.value) {
        const file = await voiceRecorderRef.value.finishAndGetFile()
        if (file) {
            await handleVoiceRecorded(file)
        }
        return
    }
    await sendMessage()
}

const handleFileChange = async (event, type) => {
    const files = event.target.files
    await queueAndUploadFiles(files, type)
    event.target.value = ''
}

const handleFilesDropped = async (files) => {
    await queueAndUploadFiles(files)
}

const removeAttachment = async (id) => {
    const index = attachments.value.findIndex((a) => a.id === id)
    if (index !== -1) {
        const item = attachments.value[index]
        if (item.preview) {
            URL.revokeObjectURL(item.preview)
        }
        attachments.value.splice(index, 1)

        // If successfully uploaded, invoke cleanup API
        if (item.mediaId) {
            try {
                await api.post(apiConfig.deleteChatMessageFile, {
                    media_id: item.mediaId
                })
            } catch (err) {
                schoolConsole.error('Не удалось очистить непривязанный медиафайл', err)
            }
        }
    }
}

const retryUpload = async (id) => {
    const target = attachments.value.find((a) => a.id === id)
    if (!target) return

    try {
        await uploadAttachmentToServer(target)
    } catch (error) {
        errorModalStore.openErrorModal(
            getApiErrorMessage(
                error,
                'Не удалось загрузить файл на сервер. Пожалуйста, попробуйте позже.'
            )
        )
    }
}

// Fire-and-forget: сообщение сразу появляется в чате, файлы грузятся уже в пузыре сообщения
const sendMessage = async () => {
    if (chatStore.editingMessage) {
        const rawEditId = chatStore.editingMessage.id || chatStore.editingMessage.serverId
        const editId =
            typeof rawEditId === 'string' && rawEditId.startsWith('server-')
                ? Number(rawEditId.slice(7))
                : rawEditId
        if (!editId) {
            errorModalStore.openErrorModal('Не удалось определить сообщение для редактирования')
            return
        }
        const trimmedText = message.value.trim()
        if (!trimmedText) {
            errorModalStore.openErrorModal('Текст сообщения не может быть пустым')
            return
        }
        if (attachments.value.length > 0) {
            errorModalStore.openErrorModal(
                'Нельзя прикреплять файлы при редактировании сообщения'
            )
            return
        }

        const editResult = await chatStore.updateMessageApiAndEmit(editId, trimmedText)
        if (!editResult?.success) {
            errorModalStore.openErrorModal(
                editResult?.message || 'Не удалось обновить сообщение'
            )
            return
        }

        chatStore.clearEditingMessage()
        message.value = ''
        nextTick(() => {
            editorRef.value?.clear()
            editorRef.value?.keepFocus()
        })
        emit('layout-change')
        return
    }

    if (!message.value.trim() && attachments.value.length === 0) return

    const hasError = attachments.value.some((a) => a.status === 'error')
    if (hasError) {
        errorModalStore.openErrorModal('Пожалуйста, удалите файлы с ошибкой или нажмите повторить')
        return
    }

    let chatId = currentChat.value?.id
    if (!chatId) {
        errorModalStore.openErrorModal('Чат не выбран')
        return
    }

    if (currentChat.value?.is_draft || String(chatId).startsWith('draft_')) {
        try {
            chatId = await chatStore.promoteDraftChatIfNeeded(chatId)
            if (router) {
                await router.replace({ name: 'chat', params: { chatId: String(chatId) } })
            }
        } catch (err) {
            errorModalStore.openErrorModal(err.message || 'Ошибка при создании диалога')
            return
        }
    }

    const replyTarget = props.replyTo ? { ...props.replyTo } : null
    const replyReference = replyTarget ? chatStore.buildMessageReference(replyTarget) : null
    const attachmentsToSend = attachments.value.slice()
    const attachmentChunks = attachmentsToSend.length
        ? chunkArray(attachmentsToSend, MEDIA_GROUP_LIMIT)
        : [[]]
    const baseText = message.value.trim()
    const now = new Date()
    const tempMessages = []

    attachmentChunks.forEach((chunk, index) => {
        const textToSend = index === 0 ? baseText : ''
        const tempId = `temp_${Date.now()}_${index}_${Math.random().toString(36).substr(2, 9)}`
        const optimisticAttachments = chunk.map(buildOptimisticAttachment)
        const mediaIds = optimisticAttachments.map((a) => a.mediaId).filter(Boolean)

        const optimisticMessage = {
            id: tempId,
            chat_id: chatId,
            text: textToSend,
            attachments: optimisticAttachments,
            media_url: optimisticAttachments[0]?.url || 'none',
            reply_to: index === 0 ? replyReference : null,
            forwarded_from: null,
            direction: 'to',
            date: new Date(now.getTime() + index).toISOString(),
            created_at: new Date(now.getTime() + index)
                .toISOString()
                .replace('T', ' ')
                .split('.')[0],
            read: false,
            delivered: false,
            isSelected: false,
            _pending: true,
            _failed: false,
            _retryOptions: {
                text: textToSend,
                mediaIds,
                replyTo: index === 0 ? replyTarget : null,
                optimisticAttachments
            }
        }

        chatStore.messages.push(optimisticMessage)
        tempMessages.push({
            tempId,
            textToSend,
            sourceAttachments: chunk,
            replyTo: index === 0 ? replyTarget : null,
            optimisticAttachments
        })
    })

    message.value = ''
    attachments.value = []
    props.replyTo && chatStore.clearReplyToMessage()

    nextTick(() => {
        editorRef.value?.clear()
        editorRef.value?.keepFocus()
    })
    emit('send', chatId)
    emit('layout-change')

    const sendAsync = async () => {
        for (const item of tempMessages) {
            const msg = chatStore.messages.find((m) => m.id === item.tempId)
            try {
                const uploadedMediaIds = []

                for (let index = 0; index < item.sourceAttachments.length; index += 1) {
                    const sourceAttachment = item.sourceAttachments[index]
                    const optimisticAttachment = item.optimisticAttachments[index]

                    if (!sourceAttachment.mediaId) {
                        const payload = await uploadAttachmentToServer(
                            sourceAttachment,
                            [optimisticAttachment],
                            chatId
                        )
                        sourceAttachment.mediaId =
                            payload.media_id || payload.asset_id || sourceAttachment.mediaId
                        sourceAttachment.mediaUrl =
                            normalizeUploadedMediaUrl(payload.url) || sourceAttachment.mediaUrl
                    }

                    if (sourceAttachment.mediaId) {
                        uploadedMediaIds.push(sourceAttachment.mediaId)
                    }
                }

                if (
                    item.sourceAttachments.length &&
                    uploadedMediaIds.length !== item.sourceAttachments.length
                ) {
                    throw new Error('Не все файлы были загружены')
                }

                if (msg) {
                    msg._retryOptions = {
                        text: item.textToSend,
                        mediaIds: uploadedMediaIds,
                        replyTo: item.replyTo,
                        optimisticAttachments: item.optimisticAttachments
                    }
                }

                const result = await chatStore.sendMessageToApiAndEmit(
                    chatId,
                    item.textToSend,
                    'none',
                    {
                        optimisticId: item.tempId,
                        mediaIds: uploadedMediaIds,
                        replyTo: item.replyTo,
                        optimisticAttachments: item.optimisticAttachments
                    }
                )
                if (!result?.success) {
                    throw new Error(result?.message || 'Сообщение не сохранено')
                }

                item.sourceAttachments.forEach((a) => {
                    if (a.preview && a.mediaUrl) {
                        URL.revokeObjectURL(a.preview)
                    }
                })
            } catch (error) {
                if (msg) {
                    msg._pending = false
                    msg._failed = true
                    msg.attachments = Array.isArray(msg.attachments)
                        ? msg.attachments.map((attachment) => ({ ...attachment, status: 'error' }))
                        : msg.attachments
                }
                errorModalStore.openErrorModal(
                    getApiErrorMessage(error, error.message || 'Не удалось отправить сообщение')
                )
            }
        }
    }
    sendAsync()
}

function cancelEdit() {
    chatStore.clearEditingMessage()
    message.value = ''
    editorRef.value?.setInnerText('')
}

defineExpose({
    cancelEdit,
    handleFilesDropped
})

const handleGlobalPaste = (event) => {
    const clipboardData = event.clipboardData || window.clipboardData
    const pastedText = clipboardData.getData('text/plain')

    if (!pastedText) return

    event.preventDefault()
    editorRef.value?.insertText(pastedText)
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside)
    document.addEventListener('paste', handleGlobalPaste)
})

watch(
    () => currentChat.value?.id,
    () => {
        if (attachments.value.length > 0) {
            attachments.value.forEach(async (a) => {
                if (a.preview) {
                    URL.revokeObjectURL(a.preview)
                }
                if (a.mediaId) {
                    try {
                        await api.post(apiConfig.deleteChatMessageFile, {
                            media_id: a.mediaId
                        })
                    } catch (err) {
                        schoolConsole.error(
                            'Не удалось очистить непривязанный медиафайл при смене чата',
                            err
                        )
                    }
                }
            })
            attachments.value = []
        }
    }
)

watch(
    () => [
        attachments.value.length,
        attachments.value.map((item) => `${item.id}:${item.status}:${item.progress}`).join('|'),
        message.value
    ],
    () => {
        nextTick(() => emit('layout-change'))
    },
    { flush: 'post' }
)

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside)
    document.removeEventListener('paste', handleGlobalPaste)
    clearTimeout(hideAttachmentTimeout.value)
    clearTimeout(hidePickerTimeout.value)
    hideAttachmentTimeout.value = null
    hidePickerTimeout.value = null
    attachments.value.forEach(async (a) => {
        if (a.preview) {
            URL.revokeObjectURL(a.preview)
        }
        if (a.mediaId) {
            try {
                await api.post(apiConfig.deleteChatMessageFile, {
                    media_id: a.mediaId
                })
            } catch (err) {
                schoolConsole.error(
                    'Не удалось очистить непривязанный медиафайл при размонтировании',
                    err
                )
            }
        }
    })
    attachments.value = []
    chatStore.cleanupVoiceRecording()
})

const handleClickOutside = () => {
    if (isMobileTrue.value) {
        showPicker.value = false
        showAttachmentMenu.value = false
    }
}

const emojiUnifiedToNative = (unified) =>
    String(unified || '')
        .split('-')
        .map((code) => Number.parseInt(code, 16))
        .filter((code) => Number.isFinite(code))
        .map((code) => String.fromCodePoint(code))
        .join('')

const getSelectedEmojiText = (emoji) =>
    emoji?.native || emoji?.emoji || emoji?.char || emojiUnifiedToNative(emoji?.unified)

const toggleEmojiPicker = (event) => {
    event?.stopPropagation?.()
    showPicker.value = !showPicker.value
    showAttachmentMenu.value = false
}

const insertEmoji = (emoji) => {
    const value = getSelectedEmojiText(emoji)
    if (!value) return
    editorRef.value?.insertText(value)
    showPicker.value = false
}

const handleMouseMoveEmoji = () => {
    clearTimeout(hidePickerTimeout.value)
    emojiPickerRef.value?.schedulePickerWarmup?.()
}

const handleMouseLeaveEmoji = () => {
    if (isMobileTrue.value) return
    hidePickerTimeout.value = setTimeout(() => {
        showPicker.value = false
    }, 300)
}

const handleMouseMoveEmojiPicker = () => {
    clearTimeout(hidePickerTimeout.value)
}

const handleMouseLeaveEmojiPicker = () => {
    if (isMobileTrue.value) return
    hidePickerTimeout.value = setTimeout(() => {
        showPicker.value = false
    }, 300)
}

const handleMouseMoveAttachment = () => {
    if (!isMobileTrue.value) {
        clearTimeout(hideAttachmentTimeout.value)
        showAttachmentMenu.value = true
        if (showPicker.value) {
            showPicker.value = false
        }
    }
}

const handleMouseLeaveAttachment = () => {
    if (!isMobileTrue.value) {
        hideAttachmentTimeout.value = setTimeout(() => {
            showAttachmentMenu.value = false
        }, 300)
    }
}

const handleMouseMoveAttachmentMenu = () => {
    if (!isMobileTrue.value) {
        clearTimeout(hideAttachmentTimeout.value)
    }
}

const handleMouseLeaveAttachmentMenu = () => {
    if (!isMobileTrue.value) {
        hideAttachmentTimeout.value = setTimeout(() => {
            showAttachmentMenu.value = false
        }, 300)
    }
}

const editingFileObj = ref(null)

const openCropper = (fileObj) => {
    editingFileObj.value = fileObj
}

const saveCroppedImage = async ({ file, preview, name }) => {
    const target = attachments.value.find((a) => a.id === editingFileObj.value.id)
    if (target) {
        if (target.preview) {
            URL.revokeObjectURL(target.preview)
        }
        target.file = file
        target.preview = preview
        target.name = name
        target.status = 'queued'
        target.width = null
        target.height = null
        target.duration = 0
        target.orientation = 'square'
        target.progress = 0
        target.mediaUrl = null
        target.mediaId = null
        void enrichAttachmentMeta(target)
    }
    editingFileObj.value = null
}

watch(
    () => chatStore.editingMessage,
    (msg) => {
        if (msg) {
            message.value = msg.text
            nextTick(() => {
                editorRef.value?.setInnerText(msg.text)
                editorRef.value?.keepFocus()
            })
        }
    }
)
</script>

<template>
    <div class="message__input__box f fdc g6 f-sh">
        <AttachedFilesList
            :attachments="attachments"
            @remove="removeAttachment"
            @retry="retryUpload"
            @edit-image="openCropper"
        />
        <FileUploadStatus
            :progress="uploadProgress"
            :is-uploading="isUploading"
            :file-name="uploadingFileName"
        />

        <div v-if="chatStore.editingMessage" class="editing-indicator f fjcsb faic g6">
            <div class="truncate f fdc">
                <p>Редактирование сообщения:</p>
                <strong>{{ chatStore.editingMessage.text }}</strong>
            </div>
            <AppButton
                type="button"
                variant="ghost"
                size="sm"
                icon-only
                @click="cancelEdit"
            >
                <AppIcon name="back-arrow" />
            </AppButton>
        </div>
        <div v-else-if="replyTo" class="reply-preview f fjcsb faic g6">
            <div class="reply-content">
                <div class="reply-author fw-600">
                    {{ replyTo.author || 'Участник' }}
                </div>
                <div class="reply-text">{{ replyTo.text }}</div>
            </div>
            <AppButton
                type="button"
                variant="ghost"
                size="sm"
                icon-only
                @click="chatStore.clearReplyToMessage()"
            >
                <AppIcon name="back-arrow" />
            </AppButton>
        </div>
        <div class="f falie g6 relative">
            <AttachmentMenu
                :show-attachment-menu="showAttachmentMenu"
                @change="handleFileChange"
                @mouse-move="handleMouseMoveAttachment"
                @mouse-leave="handleMouseLeaveAttachment"
                @mouse-move-menu="handleMouseMoveAttachmentMenu"
                @mouse-leave-menu="handleMouseLeaveAttachmentMenu"
                @click="toggleAttachment"
            />

            <EmojiPickerWrapper
                ref="emojiPickerRef"
                :show-picker="showPicker"
                :is-mobile-true="isMobileTrue"
                @select="insertEmoji"
                @toggle="toggleEmojiPicker"
                @mouse-move="handleMouseMoveEmoji"
                @mouse-leave="handleMouseLeaveEmoji"
                @mouse-move-picker="handleMouseMoveEmojiPicker"
                @mouse-leave-picker="handleMouseLeaveEmojiPicker"
            />

            <MessageEditor
                ref="editorRef"
                v-model="message"
                :editing-message="editingMessage"
                @keydown-enter="sendMessage"
            />

            <VoiceMessageRecorder
                ref="voiceRecorderRef"
                :disabled="isUploading"
                @recorded="handleVoiceRecorded"
            />

            <AppButton
                type="button"
                variant="primary"
                size="sm"
                icon-only
                @click="handleSendButtonClick"
                :aria-label="
                    isRecordingVoice ? 'Отправить голосовое сообщение' : 'Отправить сообщение'
                "
            >
                <AppIcon name="send" />
            </AppButton>
        </div>
        <CropImageModal
            v-if="editingFileObj"
            :file-obj="editingFileObj"
            @save="saveCroppedImage"
            @close="editingFileObj = null"
        />
    </div>
</template>
