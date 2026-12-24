<script setup>
import { computed } from 'vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'
import {
    getMessageFileItems,
    isAudioFileItem,
    isVisualFileItem,
    isVoiceFileItem
} from '@/shared/media/useFileItems.js'
import { calculateSingleVisualBox } from '@/features/chat/composables/useMessageMediaLayout.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import MessageMediaTile from './MessageMediaTile.vue'
import MessageReference from './MessageReference.vue'

const props = defineProps({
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
const { width, height } = useWindowSize()

const isMobileTrue = computed(() => width.value <= 1040)

const attachments = computed(() => getMessageFileItems(props.message))
const messageText = computed(() => String(props.message?.text || '').trim())
const attachmentCounts = computed(() => ({
    visual: attachments.value.filter(isVisualFileItem).length,
    audio: attachments.value.filter(isAudioFileItem).length
}))
const voiceOnly = computed(() => attachments.value.length > 0 && attachments.value.every(isVoiceFileItem))
const mediaOnly = computed(() => attachments.value.length > 0 && !messageText.value)
const plainText = computed(() => Boolean(messageText.value) && !attachments.value.length &&
    !props.message.reply_to && !props.message.forwarded_from && !props.message._failed)
const orderedAttachments = computed(() => {
    const rank = (attachment) => isAudioFileItem(attachment) ? 2 : isVisualFileItem(attachment) ? 0 : 1
    return [...attachments.value].sort((a, b) => rank(a) - rank(b))
})

const attachmentsContainerStyle = computed(() => {
    const items = attachments.value
    if (items.length !== 1 || !isVisualFileItem(items[0])) return null
    const box = calculateSingleVisualBox({
        message: props.message,
        attachment: items[0],
        index: 0,
        naturalMediaMeta: chatStore.naturalMediaMeta,
        viewportWidth: Number(width.value || 1280),
        viewportHeight: Number(height.value || 820),
        isMobile: isMobileTrue.value
    })
    return box ? { width: `${box.width}px`, height: `${box.height}px`, maxWidth: 'none' } : null
})

const mediaGridClass = computed(() => {
    const count = attachments.value.length
    const { visual, audio } = attachmentCounts.value
    return [
        `message-media-grid--count-${Math.min(count, 10)}`,
        visual === count ? 'message-media-grid--visual-only' : 'message-media-grid--mixed',
        visual === 1 && count > 1 ? 'message-media-grid--single-visual' : '',
        audio === count ? 'message-media-grid--audio-only' : ''
    ]
})

function formatDate(date) {
    if (!date) return ''
    const d = new Date(date.replace(' ', 'T'))
    return d.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
}

const deliveryState = computed(() => {
    const message = props.message
    if (!message || message.direction !== 'to') return null
    if (message._pending) return 'pending'
    if (message.read) return 'read'
    if (message.delivered) return 'delivered'
    return 'sent'
})

function handleSelectionClick(event) {
    if (!chatStore.getSelectedMessages?.length || props.message._pending || props.message._failed) return
    if (event.target.closest('.message-selection-check')) return
    event.preventDefault()
    event.stopPropagation()
    chatStore.toggleSelection(props.message.id)
}

function replyOnDoubleClick(event) {
    if (!event.target.closest('.message__item')) return
    if (event.target.closest('button, input, a, [contenteditable], [role="slider"], .message-media-tile')) return
    if (props.message._pending || props.message._failed || props.message.isSelected || chatStore.getSelectedMessages?.length) return
    window.getSelection()?.removeAllRanges()
    emit('reply-to-message', props.message)
}
</script>

<template>
    <div
        :data-message-id="message.id"
        class="message__item__content f w-100"
        :class="[
            message.isSelected ? 'selected' : '',
            message.direction === 'from' ? 'received' : 'sent',
            mediaOnly ? 'message__item__content--media-only' : '',
            isSearchResultMessage ? 'message__item__content--search-result' : '',
            isActiveSearchMessage ? 'message__item__content--search-active' : ''
        ]"
        @click.capture="handleSelectionClick"
        @dblclick="replyOnDoubleClick"
    >
        <AppCheckbox
            v-if="message.isSelected"
            :id="`checkbox-${message.id}`"
            :model-value="true"
            class="message-selection-check"
            aria-label="Снять выделение сообщения"
            @update:model-value="chatStore.toggleSelection(message.id)"
        />
        <div
            class="message__item f fdc g2"
            :class="[
                message.direction === 'from' ? 'received' : 'sent',
                mediaOnly ? 'message__item--media-only' : '',
                voiceOnly ? 'message__item--voice-only' : '',
                plainText ? 'message__item--plain' : ''
            ]"
        >
                <MessageReference
                    v-if="message.reply_to"
                    :reference="message.reply_to"
                    :owner-direction="message.direction"
                    clickable
                    @activate="emit('scroll-to-message', message.reply_to.id)"
                />
                <MessageReference
                    v-if="message.forwarded_from"
                    :reference="message.forwarded_from"
                    :owner-direction="message.direction"
                    context-label="Переслано от"
                />

                <div
                    v-if="attachments.length > 0"
                    class="message-attachments-container g4"
                    :class="mediaGridClass"
                    :style="attachmentsContainerStyle"
                >
                    <MessageMediaTile
                        v-for="(att, idx) in orderedAttachments"
                        :key="`${message.id}-att-${idx}`"
                        :message="message"
                        :att="att"
                        :idx="idx"
                        @media-loaded="emit('media-loaded')"
                        @reply-to-message="emit('reply-to-message', $event)"
                    />

                </div>

                <p v-if="messageText" class="message__item__content__text">
                    {{ messageText }}
                </p>
                <div class="f g2 faic fjcs message__item__footer">
                    <p class="message__item__time">
                        {{ formatDate(message.date) }}
                    </p>
                    <div
                        v-if="message.direction === 'to' && !message._failed"
                        :key="`message-status-${message.id}-${deliveryState}`"
                        class="if faic fjcc"
                        :class="['message__item__content__check', deliveryState]"
                    >
                        <template v-if="deliveryState === 'pending'">
                            <AppIcon name="clock" :size="14" />
                        </template>
                        <template v-else-if="deliveryState === 'sent'">
                            <AppIcon name="check" :size="15" :stroke-width="2.4" />
                        </template>
                        <template v-else>
                            <AppIcon name="check-double" :size="20" :stroke-width="1.8" />
                        </template>
                    </div>
                </div>
                <div v-if="message._failed" class="f faic g12 mt-4 fjce failed-message-options">
                    <span class="failed-message-text">Не отправлено</span>
                    <AppButton
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="chatStore.retrySendMessage(message)"
                    >
                        <AppIcon name="refresh" size="14" />
                        <span>Повторить</span>
                    </AppButton>
                    <AppButton
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="chatStore.removeFailedMessage(message.id)"
                    >
                        <AppIcon name="cross" size="14" />
                        <span>Удалить</span>
                    </AppButton>
                </div>
        </div>
    </div>
</template>
