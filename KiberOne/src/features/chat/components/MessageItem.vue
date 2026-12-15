<script setup>
import { computed } from 'vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'
import {
    getFileItemName,
    getMessageFileItems,
    isAudioFileItem,
    isVisualFileItem
} from '@/shared/media/useFileItems.js'
import { calculateSingleVisualBox } from '@/features/chat/composables/useMessageMediaLayout.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import MessageMediaTile from './MessageMediaTile.vue'

defineProps({
    message: {
        type: Object,
        required: true
    },
    isSearchResultMessage: {
        type: Boolean,
        default: false
    },
    isActiveSearchMessage: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['media-loaded', 'reply-to-message', 'scroll-to-message'])

const chatStore = useChatStore()
const { width } = useWindowSize()

const isMobileTrue = computed(() => width.value <= 1040)

const getMessageAttachments = getMessageFileItems
const isAudioAttachment = isAudioFileItem
const isVisualAttachment = isVisualFileItem

function getMessageText(message) {
    return String(message?.text || '').trim()
}

function shouldShowMessageText(message) {
    return getMessageText(message).length > 0
}

function hasOnlyAudioAttachments(message) {
    const attachments = getMessageAttachments(message)
    return attachments.length > 0 && attachments.every(isAudioAttachment)
}

function isMediaOnlyMessage(message) {
    const attachments = getMessageAttachments(message)
    return (
        attachments.length > 0 &&
        !shouldShowMessageText(message) &&
        !hasOnlyAudioAttachments(message)
    )
}

function shouldOverlayMessageMeta(message) {
    return isMediaOnlyMessage(message)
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

function getSingleVisualAttachment(message) {
    const attachments = getMessageAttachments(message)
    if (attachments.length !== 1) return null

    const attachment = attachments[0]
    return isVisualAttachment(attachment) ? attachment : null
}

function getAttachmentsContainerStyle(message) {
    const attachment = getSingleVisualAttachment(message)
    if (!attachment) return null

    const box = getSingleVisualBox(message, attachment, 0)
    if (!box) return null

    return {
        width: `${box.width}px`,
        height: `${box.height}px`,
        maxWidth: 'none'
    }
}

function getMediaGridClass(message) {
    const attachments = getMessageAttachments(message)
    const visualCount = attachments.filter(isVisualAttachment).length
    const audioCount = attachments.filter(isAudioAttachment).length

    return [
        `message-media-grid--count-${Math.min(attachments.length, 10)}`,
        visualCount === attachments.length
            ? 'message-media-grid--visual-only'
            : 'message-media-grid--mixed',
        audioCount === attachments.length ? 'message-media-grid--audio-only' : '',
        isMediaOnlyMessage(message) ? 'message-media-grid--media-only' : ''
    ]
}

function formatDate(date) {
    if (!date) return ''
    const d = new Date(date.replace(' ', 'T'))
    return d.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
}

function getMessageDeliveryState(message) {
    if (!message || message.direction !== 'to') return null
    if (message._pending) return 'pending'
    if (message.read) return 'read'
    if (message.delivered) return 'delivered'
    return 'sent'
}

function getMessageSelectionStyle(message) {
    if (!message?.isSelected) return null
    const index = Number(message.selectionAnimationIndex || 0)
    return {
        '--selection-delay': `${Math.max(0, index) * 45}ms`
    }
}

function getFileName(url) {
    return getFileItemName({ url })
}

function getMessageReferenceText(reference) {
    if (!reference) return ''
    const text = String(reference.text || '').trim()
    if (text) return text
    if (reference.media_url && reference.media_url !== 'none') {
        return getFileName(reference.media_url) || 'Файл'
    }
    return 'Сообщение'
}
</script>

<template>
    <div
        :data-message-id="message.id"
        class="message__item__content f w-100"
        :class="[
            message.isSelected ? 'selected' : '',
            message.direction === 'from' ? 'received' : 'sent',
            isMediaOnlyMessage(message) ? 'message__item__content--media-only' : '',
            isSearchResultMessage ? 'message__item__content--search-result' : '',
            isActiveSearchMessage ? 'message__item__content--search-active' : ''
        ]"
        :style="getMessageSelectionStyle(message)"
    >
        <div
            class="message__item f fdc g6"
            :class="[
                message.direction === 'from' ? 'received' : 'sent',
                isMediaOnlyMessage(message) ? 'message__item--media-only' : ''
            ]"
        >
            <div class="checkbox__input">
                <input
                    type="checkbox"
                    :id="'checkbox-' + message.id"
                    :name="'chat_message_selected_' + message.id"
                    :checked="message.isSelected"
                    @change="chatStore.toggleSelection(message.id)"
                    aria-label="Выбрать сообщение"
                    hidden
                />
                <label :for="'checkbox-' + message.id" class="checkbox__stock">
                    <div class="checkbox checkbox__inactive relative f faic fjcc">
                        <AppIcon name="square-checkbox" />
                        <AppIcon
                            :class="[
                                'checkbox',
                                'checkbox__active',
                                message.isSelected ? 'active' : ''
                            ]"
                            name="check-circle"
                        />
                    </div>
                </label>
            </div>
            <template>
                <AppButton
                    v-if="message.reply_to"
                    type="button"
                    class="message-quote message-quote--button"
                    @click.stop="emit('scroll-to-message', message.reply_to.id)"
                >
                    <span class="message-quote__label">Ответ</span>
                    <span class="message-quote__author">{{
                        message.reply_to.author || 'Участник'
                    }}</span>
                    <span class="message-quote__text">{{
                        getMessageReferenceText(message.reply_to)
                    }}</span>
                </AppButton>
                <div v-if="message.forwarded_from" class="message-forward-label">Переслано</div>
                <div v-if="message.forwarded_from" class="message-quote message-quote--forwarded">
                    <span class="message-quote__author">{{
                        message.forwarded_from.author || 'Участник'
                    }}</span>
                    <span class="message-quote__text">{{
                        getMessageReferenceText(message.forwarded_from)
                    }}</span>
                </div>

                <div
                    v-if="getMessageAttachments(message).length > 0"
                    class="message-attachments-container"
                    :class="getMediaGridClass(message)"
                    :style="getAttachmentsContainerStyle(message)"
                >
                    <MessageMediaTile
                        v-for="(att, idx) in getMessageAttachments(message)"
                        :key="`${message.id}-att-${idx}`"
                        :message="message"
                        :att="att"
                        :idx="idx"
                        @media-loaded="emit('media-loaded')"
                        @reply-to-message="emit('reply-to-message', $event)"
                    />

                    <div
                        v-if="shouldOverlayMessageMeta(message)"
                        class="message-media-meta f faic g4"
                        :class="
                            message.direction === 'to'
                                ? 'message-media-meta--sent'
                                : 'message-media-meta--received'
                        "
                    >
                        <span>{{ formatDate(message.date) }}</span>
                        <span
                            v-if="message.direction === 'to' && !message._failed"
                            :key="`message-status-overlay-${message.id}-${getMessageDeliveryState(message)}`"
                            :class="[
                                'message__item__content__check',
                                'message__item__content__check--overlay',
                                getMessageDeliveryState(message)
                            ]"
                        >
                            <template v-if="getMessageDeliveryState(message) === 'pending'">
                                <AppIcon name="clock" :size="13" />
                            </template>
                            <template v-else-if="getMessageDeliveryState(message) === 'sent'">
                                <AppIcon name="check" :size="14" :stroke-width="2.4" />
                            </template>
                            <template v-else>
                                <AppIcon name="check-double" :size="18" :stroke-width="1.8" />
                            </template>
                        </span>
                    </div>
                </div>

                <p v-if="shouldShowMessageText(message)" class="message__item__content__text">
                    {{ getMessageText(message) }}
                </p>
                <div
                    v-if="!shouldOverlayMessageMeta(message)"
                    class="f g6 w-100 message__item__footer"
                >
                    <p
                        class="message__item__time w-100 f"
                        :class="[message.direction === 'to' ? 'fjce' : 'fjcs']"
                    >
                        {{ formatDate(message.date) }}
                    </p>
                    <div
                        v-if="message.direction === 'to' && !message._failed"
                        :key="`message-status-${message.id}-${getMessageDeliveryState(message)}`"
                        :class="['message__item__content__check', getMessageDeliveryState(message)]"
                    >
                        <template v-if="getMessageDeliveryState(message) === 'pending'">
                            <AppIcon name="clock" :size="14" />
                        </template>
                        <template v-else-if="getMessageDeliveryState(message) === 'sent'">
                            <AppIcon name="check" :size="15" :stroke-width="2.4" />
                        </template>
                        <template v-else>
                            <AppIcon name="check-double" :size="20" :stroke-width="1.8" />
                        </template>
                    </div>
                </div>
                <div v-if="message._failed" class="f faic g12 mt-4 failed-message-options">
                    <span class="failed-message-text">Не отправлено</span>
                    <AppButton
                        type="button"
                        class="btn-retry-msg f faic g4 pointer"
                        @click="chatStore.retrySendMessage(message)"
                    >
                        <AppIcon name="refresh" size="14" />
                        <span>Повторить</span>
                    </AppButton>
                    <AppButton
                        type="button"
                        class="btn-remove-msg f faic g4 pointer"
                        @click="chatStore.removeFailedMessage(message.id)"
                    >
                        <AppIcon name="cross" size="14" />
                        <span>Удалить</span>
                    </AppButton>
                </div>
            </template>
        </div>
    </div>
</template>
