<script setup>
import { computed, onBeforeUnmount } from 'vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { copyToClipboard } from '@/shared/lib/clipboard.js'
import { useMessageActions } from '../composables/useMessageActions.js'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'
import {
    formatFileItemSize,
    getFileItemExtensionLabel,
    getFileItemIcon,
    getFileItemName,
    getMediaOrientation,
    getMessageFileItems,
    isAudioFileItem,
    isImageFileItem,
    isVideoFileItem,
    isVisualFileItem,
    normalizeFileUrl as normalizeMediaUrl
} from '@/shared/media/useFileItems.js'
import {
    calculateSingleVisualBox,
    getAttachmentMediaKey,
    getMessageMediaKey,
    resolveAttachmentOrientation
} from '@/features/chat/composables/useMessageMediaLayout.js'
import { buildPreviewFileNode, downloadFileItem } from '@/shared/media/filePreviewHelpers.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import ChatAudioPlayer from './ChatAudioPlayer.vue'
import ChatVoiceMessage from './ChatVoiceMessage.vue'
import ForwardModal from './ForwardModal.vue'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'

defineProps({
    message: {
        type: Object,
        required: true
    },
    att: {
        type: Object,
        required: true
    },
    idx: {
        type: Number,
        required: true
    }
})

const emit = defineEmits(['media-loaded', 'reply-to-message'])

const chatStore = useChatStore()
const modalStore = useModalStore()
const { deleteMessageWithConfirm } = useMessageActions()
const { width } = useWindowSize()

const isMobileTrue = computed(() => width.value <= 1040)

const attachmentClickTimers = new Map()
const videoHoverTimers = new WeakMap()

const getMessageAttachments = getMessageFileItems
const isImageAttachment = isImageFileItem
const isVideoAttachment = isVideoFileItem
const isAudioAttachment = isAudioFileItem
const isVisualAttachment = isVisualFileItem

function getAttachmentSelectionKey(message, index) {
    return `${getMessageMediaKey(message)}:${index}`
}

function setMediaNaturalMeta(message, index, event) {
    const target = event?.target
    if (!target) return

    const w = Number(target.naturalWidth || target.videoWidth || 0)
    const h = Number(target.naturalHeight || target.videoHeight || 0)
    if (!w || !h) return

    if (chatStore.naturalMediaMeta) {
        chatStore.naturalMediaMeta[getAttachmentMediaKey(message, index)] = {
            width: w,
            height: h,
            orientation: getMediaOrientation(w, h)
        }
    }

    emit('media-loaded')
}

function getAttachmentOrientation(message, attachment, index) {
    return resolveAttachmentOrientation(message, attachment, index, chatStore.naturalMediaMeta)
}

function getAttachmentTileClass(message, attachment, index) {
    const isAudio = isAudioAttachment(attachment)
    return [
        `message-media-tile--${isVisualAttachment(attachment) ? 'visual' : isAudio ? 'audio' : 'file'}`,
        `message-media-tile--${getAttachmentOrientation(message, attachment, index)}`,
        isVideoAttachment(attachment) ? 'message-media-tile--video' : '',
        isAudio ? 'message-media-tile--audio' : ''
    ]
}

function getAttachmentTileTag(attachment) {
    return isAudioAttachment(attachment) ? 'div' : 'button'
}

function isAttachmentSelectionMode(message) {
    // If the message is selected and has more than 1 attachment
    const attachments = getMessageAttachments(message)
    return Boolean(message?.isSelected && attachments.length > 1)
}

function isAttachmentDeselected(message, index) {
    return Boolean(
        (chatStore.attachmentSelectionState || {})[getAttachmentSelectionKey(message, index)]
    )
}

function toggleAttachmentDeselected(message, index) {
    const key = getAttachmentSelectionKey(message, index)
    if (chatStore.attachmentSelectionState) {
        chatStore.attachmentSelectionState[key] = !chatStore.attachmentSelectionState[key]
    }
}

function clearAttachmentClickTimer(key) {
    const timer = attachmentClickTimers.get(key)
    if (timer) {
        window.clearTimeout(timer)
        attachmentClickTimers.delete(key)
    }
}

function handleAttachmentTileClick(message, attachment, index) {
    if (isAudioAttachment(attachment)) return
    if (isAttachmentSelectionMode(message)) {
        toggleAttachmentDeselected(message, index)
        return
    }

    const key = getAttachmentSelectionKey(message, index)
    clearAttachmentClickTimer(key)
    const timer = window.setTimeout(() => {
        attachmentClickTimers.delete(key)
        openAttachmentPreview(attachment, message)
    }, 180)
    attachmentClickTimers.set(key, timer)
}

function handleAttachmentTileDblClick(message, index) {
    clearAttachmentClickTimer(getAttachmentSelectionKey(message, index))
    emit('reply-to-message', message)
}

function downloadAttachment(attachment) {
    downloadFileItem(attachment)
}

function handleAttachmentContextMenu(event, message, attachment) {
    event.preventDefault()
    event.stopPropagation()
    const items = [
        { label: 'Скачать', action: () => downloadAttachment(attachment) },
        { label: 'Ответить', action: () => emit('reply-to-message', message) },
        {
            label: 'Переслать',
            action: () => {
                chatStore.setForwardMessage(message)
                modalStore.openModal('Переслать', ForwardModal)
            }
        },
        {
            label: 'Скопировать',
            action: () => {
                const text = String(message?.text || '').trim() || getAttachmentName(attachment)
                void copyToClipboard(text)
            }
        },
        {
            label: 'Удалить',
            action: () => deleteMessageWithConfirm(message)
        }
    ]
    const menuStore = useContextMenuStore()
    menuStore.showMenu(event, items, message)
}

function handleVideoTileMouseEnter(event, attachment) {
    if (!isVideoAttachment(attachment)) return
    const tile = event.currentTarget
    const video = tile?.querySelector?.('.message-media-video')
    if (!(video instanceof HTMLVideoElement)) return

    const pending = videoHoverTimers.get(video)
    if (pending) window.clearTimeout(pending)
    const timer = window.setTimeout(() => {
        videoHoverTimers.delete(video)
        // Продолжаем с текущего кадра: без перемотки в ноль и без «перезагрузки» картинки.
        video.play?.().catch(() => {})
    }, 180)
    videoHoverTimers.set(video, timer)
}

function handleVideoTileMouseLeave(event, attachment) {
    if (!isVideoAttachment(attachment)) return
    const video = event.currentTarget?.querySelector?.('.message-media-video')
    if (!(video instanceof HTMLVideoElement)) return

    const timer = videoHoverTimers.get(video)
    if (timer) window.clearTimeout(timer)
    videoHoverTimers.delete(video)
    // Пауза на текущем кадре: при повторном наведении воспроизведение продолжается
    // с того же места, без seek'а и перерисовки кадра («моргание как подгрузка»).
    video.pause?.()
}

function getSingleVisualBox(message, attachment, index) {
    return calculateSingleVisualBox({
        message,
        attachment,
        index,
        naturalMediaMeta: chatStore.naturalMediaMeta,
        viewportWidth: Number(width.value || 1280),
        viewportHeight: typeof window !== 'undefined' ? Number(window.innerHeight || 820) : 820,
        isMobile: isMobileTrue.value
    })
}

function getAttachmentTileStyle(message, attachment, index) {
    const attachments = getMessageAttachments(message)
    if (attachments.length !== 1 || !isVisualAttachment(attachment)) return null

    const box = getSingleVisualBox(message, attachment, index)
    if (!box) return null

    return {
        width: `${box.width}px`,
        height: `${box.height}px`,
        aspectRatio: `${box.width} / ${box.height}`
    }
}

function getFileExtensionLabel(attachment) {
    return getFileItemExtensionLabel(attachment)
}

function getAttachmentFileIcon(attachment) {
    return getFileItemIcon(attachment)
}

function getAttachmentName(attachment) {
    return getFileItemName(attachment)
}

function getAttachmentSize(attachment) {
    return formatFileItemSize(attachment)
}

function getAttachmentStatusText(message, attachment) {
    if (message?._failed) return 'Не отправлено'
    if (message?._pending) return 'Отправка…'
    if (attachment?.status === 'uploading') return `${attachment.progress || 0}%`
    if (attachment?.status === 'error') return 'Ошибка'
    return ''
}

function buildPreviewNode(attachment, message) {
    return buildPreviewFileNode(attachment, {
        extra: {
            chat_id: chatStore.currentChat?.id || null,
            sender_name:
                message?.author ||
                message?.sender_name ||
                message?.sender ||
                message?.from_name ||
                '',
            sent_at: message?.date || message?.created_at || ''
        }
    })
}

function openAttachmentPreview(attachment, message) {
    const url = normalizeMediaUrl(attachment?.url)
    if (!url) return
    modalStore.openPreview(buildPreviewNode(attachment, message), url)
}

function isVoiceMessage(attachment) {
    if (attachment?.type === 'voice') return true
    const name = String(getAttachmentName(attachment)).toLowerCase()
    if (name.includes('голосовое')) return true
    return false
}

onBeforeUnmount(() => {
    attachmentClickTimers.forEach((timer) => window.clearTimeout(timer))
    attachmentClickTimers.clear()
})
</script>

<template>
    <component
        :is="getAttachmentTileTag(att)"
        :type="isAudioAttachment(att) ? null : 'button'"
        class="message-media-tile"
        :data-attachment-index="idx"
        :class="[
            getAttachmentTileClass(message, att, idx),
            isAttachmentSelectionMode(message) ? 'message-media-tile--selectable' : '',
            isAttachmentDeselected(message, idx) ? 'message-media-tile--deselected' : ''
        ]"
        :style="getAttachmentTileStyle(message, att, idx)"
        @click.stop="handleAttachmentTileClick(message, att, idx)"
        @dblclick.stop.prevent="handleAttachmentTileDblClick(message, idx)"
        @contextmenu.stop.prevent="handleAttachmentContextMenu($event, message, att)"
        @mouseenter="handleVideoTileMouseEnter($event, att)"
        @mouseleave="handleVideoTileMouseLeave($event, att)"
    >
        <template v-if="isImageAttachment(att)">
            <img
                :src="normalizeMediaUrl(att.url)"
                class="message-media-img"
                loading="lazy"
                @load="setMediaNaturalMeta(message, idx, $event)"
            />
        </template>
        <template v-else-if="isVideoAttachment(att)">
            <video
                :src="normalizeMediaUrl(att.url)"
                class="message-media-video"
                muted
                loop
                playsinline
                preload="metadata"
                @loadedmetadata="setMediaNaturalMeta(message, idx, $event)"
            />
            <span class="message-media-play f faic fjcc">
                <AppIcon name="play" :size="18" />
            </span>
        </template>
        <template v-else-if="isAudioAttachment(att)">
            <ChatVoiceMessage
                v-if="isVoiceMessage(att)"
                :src="normalizeMediaUrl(att.url)"
                :file-name="getAttachmentName(att)"
            />
            <ChatAudioPlayer
                v-else
                :src="normalizeMediaUrl(att.url)"
                :file-name="getAttachmentName(att)"
                :track-id="`${message.id}-${idx}`"
            />
        </template>
        <template v-else>
            <span class="message-media-doc-preview f fdc faic fjcc g6">
                <span class="message-media-doc-icon-wrap f faic fjcc">
                    <AppIcon :name="getAttachmentFileIcon(att)" size="42" />
                    <span class="message-media-doc-ext">{{ getFileExtensionLabel(att) }}</span>
                </span>
                <span class="message-media-doc-name">{{ getAttachmentName(att) }}</span>
                <span v-if="getAttachmentSize(att)" class="message-media-doc-size">{{
                    getAttachmentSize(att)
                }}</span>
            </span>
        </template>

        <span
            v-if="getAttachmentStatusText(message, att)"
            class="message-media-upload-state f faic fjcc"
        >
            {{ getAttachmentStatusText(message, att) }}
        </span>
    </component>
</template>
