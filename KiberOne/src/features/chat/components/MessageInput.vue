<script setup>
import { getDialogPortalTarget } from '@/shared/lib/composables/useDialogLayer.js'
import { useChatAttachmentUpload } from '../composables/useChatAttachmentUpload.js'
import { deleteChatAttachment } from '@/features/chat/services/chatApi.js'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import { unifiedToNative } from '@/vendor/emoji-mart/src/utils/index.js'

// Subcomponents
import AttachedFilesList from '@/shared/media/AttachedFilesList.vue'
import CropImageModal from '@/shared/media/CropImageModal.vue'
import FileUploadStatus from '@/shared/ui/feedback/status/FileUploadStatus.vue'
import AttachmentMenu from './AttachmentMenu.vue'
import MessageEditor from './MessageEditor.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import EmojiPickerWrapper from '@/features/chat/components/EmojiPickerWrapper.vue'
import VoiceMessageRecorder from './VoiceMessageRecorder.vue'
import { useCallStore } from '../stores/callStore.js'

const props = defineProps({
    replyTo: Object
})

const emit = defineEmits(['send', 'layout-change'])

const router = useRouter()
const { width } = useWindowSize()
const isMobileTrue = computed(() => width.value <= 1040)

const chatStore = useChatStore()
const calls = useCallStore()
const errorModalStore = useErrorModalStore()

const editingMessage = computed(() => chatStore.editingMessage)
const currentChat = computed(() => chatStore.currentChat)

const message = ref('')
const showPicker = ref(false)
const showAttachmentMenu = ref(false)
const attachments = ref([])
const voiceRecorderRef = ref(null)
const isRecordingVoice = computed(() => chatStore.isRecordingVoice)
const isSendingVoice = ref(false)

const hideAttachmentTimeout = ref(null)

const editorRef = ref(null)
const emojiPickerRef = ref(null)
const hidePickerTimeout = ref(null)

const {
    MAX_ATTACHMENTS, MEDIA_GROUP_LIMIT, MAX_FILE_SIZE_MB, isUploading, uploadProgress,
    uploadingFileName, normalizeUploadedMediaUrl, uploadAttachmentToServer, enrichAttachmentMeta,
    chunkArray, buildOptimisticAttachment
} = useChatAttachmentUpload({
    currentChat, attachments
})

const toggleAttachment = (e) => {
    e.stopPropagation()
    showAttachmentMenu.value = !showAttachmentMenu.value
    showPicker.value = false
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
    if (isSendingVoice.value || chatStore.isSubmittingVoice) return
    if (isRecordingVoice.value) {
        isSendingVoice.value = true
        const chatId = currentChat.value?.id
        try {
            const file = voiceRecorderRef.value?.finishAndGetFile
                ? await voiceRecorderRef.value.finishAndGetFile()
                : await chatStore.stopVoiceRecording?.(true)
            if (file && currentChat.value?.id === chatId) await handleVoiceRecorded(file)
        } finally {
            isSendingVoice.value = false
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
        useToastStore().addToast({ message: 'Файл удалён из вложений', groupKey: 'attachment-removed' })

        // If successfully uploaded, invoke cleanup API
        if (item.mediaId) {
            try {
                await deleteChatAttachment({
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
let isPreparingLatestHistory = false
let isPromotingDraft = false

const sendMessage = async () => {
    if (isPreparingLatestHistory) return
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

        useToastStore().addToast({ message: 'Сообщение изменено' })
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
        isPromotingDraft = true
        try {
            chatId = await chatStore.promoteDraftChatIfNeeded(chatId)
            if (router) {
                await router.replace({ name: 'chat', params: { chatId: String(chatId) } })
            }
        } catch (err) {
            errorModalStore.openErrorModal(err.message || 'Ошибка при создании диалога')
            return
        } finally {
            isPromotingDraft = false
        }
    }

    if (chatStore.hasMoreNewMessages || chatStore.isLoadingMessages) {
        isPreparingLatestHistory = true
        try {
            const ready = await chatStore.loadLatestMessages()
            if (!ready || String(currentChat.value?.id) !== String(chatId)) return
        } finally {
            isPreparingLatestHistory = false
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
            const msg = chatStore.findPendingMessage(item.tempId)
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
                useToastStore().addToast({
                    message: 'Сообщение отправлено',
                    groupKey: 'chat-message-sent'
                })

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
    if (event.defaultPrevented) return
    const target = event.target
    if (target instanceof Element && target.closest('input, textarea, select, [contenteditable], .emoji-picker')) return
    const clipboardData = event.clipboardData || window.clipboardData
    const pastedText = clipboardData?.getData('text/plain')

    if (!pastedText || !editorRef.value) return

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
        if (isPromotingDraft) return
        chatStore.cleanupVoiceRecording()
        if (attachments.value.length > 0) {
            attachments.value.forEach(async (a) => {
                if (a.preview) {
                    URL.revokeObjectURL(a.preview)
                }
                if (a.mediaId) {
                    try {
                        await deleteChatAttachment({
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
                await deleteChatAttachment({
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
    showAttachmentMenu.value = false
    if (isMobileTrue.value) {
        showPicker.value = false
    }
}

const getSelectedEmojiText = (emoji) =>
    typeof emoji === 'string' ? emoji : emoji?.native || emoji?.emoji || emoji?.char || unifiedToNative(emoji?.unified)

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
                @click="toggleAttachment"
            />

            <EmojiPickerWrapper
                ref="emojiPickerRef"
                :show-picker="showPicker"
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
                @keydown-enter="handleSendButtonClick"
            />

            <VoiceMessageRecorder
                ref="voiceRecorderRef"
                :disabled="isUploading || !!calls.call || calls.busy"
                @recorded="handleVoiceRecorded"
            />

            <AppButton
                type="button"
                variant="primary"
                size="sm"
                icon-only
                @click="handleSendButtonClick"
                :disabled="chatStore.isSubmittingVoice || isSendingVoice"
                :aria-label="
                    isRecordingVoice ? 'Отправить голосовое сообщение' : 'Отправить сообщение'
                "
            >
                <AppIcon name="send" />
            </AppButton>
        </div>
        <Teleport :to="getDialogPortalTarget()">
            <Transition name="k-modal">
                <CropImageModal
                    v-if="editingFileObj"
                    :file-obj="editingFileObj"
                    @save="saveCroppedImage"
                    @close="editingFileObj = null"
                />
            </Transition>
        </Teleport>
    </div>
</template>
