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
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import MessageMediaTile from './MessageMediaTile.vue'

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
const mediaOnly = computed(() =>
    attachments.value.length > 0 && !messageText.value && attachmentCounts.value.audio !== attachments.value.length
)
const orderedAttachments = computed(() => {
    const rank = (attachment) => isAudioFileItem(attachment) ? 2 : isVisualFileItem(attachment) ? 0 : 1
    return [...attachments.value].sort((a, b) => rank(a) - rank(b))
})

function shouldOverlayMessageMeta() {
    return false
}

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
        audio === count ? 'message-media-grid--audio-only' : '',
        mediaOnly.value ? 'message-media-grid--media-only' : ''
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

const selectionStyle = computed(() => {
    const message = props.message
    if (!message?.isSelected) return null
    const index = Number(message.selectionAnimationIndex || 0)
    return {
        '--selection-delay': `${Math.max(0, index) * 45}ms`
    }
})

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
            mediaOnly ? 'message__item__content--media-only' : '',
            isSearchResultMessage ? 'message__item__content--search-result' : '',
            isActiveSearchMessage ? 'message__item__content--search-active' : ''
        ]"
        :style="selectionStyle"
    >
        <div
            class="message__item f fdc g6"
            :class="[
                message.direction === 'from' ? 'received' : 'sent',
                mediaOnly ? 'message__item--media-only' : ''
            ]"
        >
            <div class="checkbox__input">
                <AppCheckbox
                    :id="'checkbox-' + message.id"
                    :name="'chat_message_selected_' + message.id"
                    :model-value="Boolean(message.isSelected)"
                    aria-label="Выбрать сообщение"
                    @update:model-value="chatStore.toggleSelection(message.id)"
                />
            </div>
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
                    v-if="attachments.length > 0"
                    class="message-attachments-container"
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
                            :key="`message-status-overlay-${message.id}-${deliveryState}`"
                            :class="[
                                'message__item__content__check',
                                'message__item__content__check--overlay',
                                deliveryState
                            ]"
                        >
                            <template v-if="deliveryState === 'pending'">
                                <AppIcon name="clock" :size="13" />
                            </template>
                            <template v-else-if="deliveryState === 'sent'">
                                <AppIcon name="check" :size="14" :stroke-width="2.4" />
                            </template>
                            <template v-else>
                                <AppIcon name="check-double" :size="18" :stroke-width="1.8" />
                            </template>
                        </span>
                    </div>
                </div>

                <p v-if="messageText" class="message__item__content__text">
                    {{ messageText }}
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
                        :key="`message-status-${message.id}-${deliveryState}`"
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
                <div v-if="message._failed" class="f faic g12 mt-4 failed-message-options">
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
