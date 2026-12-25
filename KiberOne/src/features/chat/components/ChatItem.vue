<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { getMediaFileName } from '@/shared/media/fileHelpers.js'
import { getFileItemName, isAudioFileItem } from '@/shared/media/useFileItems.js'
import { useAvatarUrl } from '@/shared/lib/composables/useAvatarUrl.js'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'

const chatStore = useChatStore()
const preferences = useUiPreferencesStore()
const { getAvatarUrl } = useAvatarUrl()

const props = defineProps({
    chat: Object
})

const emit = defineEmits(['select'])

const companionId = computed(() => props.chat?.companion_id || props.chat?.companion?.id || null)
const chatAvatarError = ref(false)
const companionLastVisit = computed(() => {
    if (!companionId.value) return null
    return chatStore.usersLastVisit[companionId.value] || null
})

const chatAvatarUrl = computed(() => {
    const iconUrl = props.chat?.icon
    return iconUrl ? getAvatarUrl(iconUrl) : ''
})

watch(
    () => chatAvatarUrl.value,
    () => {
        chatAvatarError.value = false
    }
)

function formatMessageDate(dateStr) {
    if (!dateStr) return ''

    const now = new Date()
    const target = new Date(dateStr)

    if (Number.isNaN(target.getTime())) return ''

    const startOfDay = (date) => new Date(date.getFullYear(), date.getMonth(), date.getDate())
    const msInDay = 24 * 60 * 60 * 1000
    const daysDiff = Math.round((startOfDay(now) - startOfDay(target)) / msInDay)

    if (daysDiff === 0) {
        return target.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
    }
    if (daysDiff === 1) {
        return 'вчера'
    }
    if (daysDiff === 2) {
        return 'позавчера'
    }

    const day = target.getDate()
    const month = target.toLocaleDateString('ru-RU', { month: 'long' })

    if (now.getFullYear() === target.getFullYear()) {
        return `${day} ${month}`
    }

    return `${target.getFullYear()} ${month} ${day}`
}

const lastMessage = computed(() => chatStore.lastMessages[props.chat.id] || null)

const isAudioUrl = (url) => /\.(mp3|wav|ogg|m4a|aac)($|\?)/i.test(String(url || ''))

const getMediaLabel = (url) => getMediaFileName(url)

const lastMessagePreviewText = computed(() => {
    const message = lastMessage.value
    if (!message) return 'Сообщений пока нет'
    if (!preferences.showChatPreviews) return 'Предпросмотр скрыт'
    const prefix = message.forwarded_from ? 'Переслано: ' : message.reply_to ? 'Ответ: ' : ''
    const text = String(message.text || '').trim()
    if (text) return `${prefix}${text}`
    if (message.media_url && message.media_url !== 'none') {
        const attachment = message.attachments?.[0]
        if (attachment && isAudioFileItem(attachment)) {
            const name = getFileItemName(attachment)
            return /^голосовое сообщение\.[a-z0-9]+$/i.test(name) ? `${prefix}Голосовое сообщение` : `${prefix}Аудио: ${name}`
        }
        if (isAudioUrl(message.media_url)) {
            return `${prefix}Аудио: ${getMediaLabel(message.media_url)}`
        }
        return `${prefix}Файл: ${getMediaLabel(message.media_url)}`
    }
    return 'Сообщение без текста'
})

const isSentByMe = computed(() => {
    if (!lastMessage.value) return false
    const senderId = lastMessage.value.user_id || lastMessage.value.sender_id
    const currentId = chatStore.chatAuthUserId || chatStore.currentUser
    return senderId == currentId
})

const getLastMessageDeliveryState = computed(() => {
    if (!lastMessage.value || !isSentByMe.value) return null
    if (lastMessage.value.read) return 'read'
    if (lastMessage.value.delivered) return 'delivered'
    return 'sent'
})

onMounted(async () => {
    if (!Object.hasOwn(chatStore.lastMessages, props.chat.id)) {
        chatStore.loadLastMessage(props.chat.id)
    }


})
</script>

<template>
    <AppButton
        variant="ghost"
        class="chat__item f faic g12 w-100"
        :aria-current="String(chatStore.currentChat?.id) === String(chat.id) ? 'true' : undefined"
        @click="emit('select', chat)"
    >
        <AppAvatar
            v-if="chatAvatarUrl || chat?.type === 'dialog'"
            :size="34"
            :src="chatAvatarUrl"
            :name="chat?.name"
            :initials="(chat?.name?.charAt(0) || '').toUpperCase()"
            wrap-class="chat-item-avatar-container f faic fjcc"
        >
            <template #dot>
                <span
                    class="chat-item-online-dot"
                    :style="{
                        background: companionLastVisit?.is_online ? 'var(--green)' : 'var(--gray)'
                    }"
                />
            </template>
        </AppAvatar>
        <div class="f fdc w-100 min-w-0">
            <div class="chat-item-heading f fjcsb faic g6">
                <b>{{ chat.name }}</b>
                <b>{{
                    lastMessage ? formatMessageDate(lastMessage.created_at || lastMessage.date) : ''
                }}</b>
            </div>
            <div class="f fjcsb faic">
                <p>{{ lastMessagePreviewText }}</p>
                <div class="f faic g6 flex-shrink-0">
                    <div
                        v-if="lastMessage && isSentByMe"
                        :key="`last-message-status-${lastMessage.id}-${getLastMessageDeliveryState}`"
                        :class="['message__item__content__check', getLastMessageDeliveryState]"
                    >
                        <template v-if="getLastMessageDeliveryState === 'sent'">
                            <AppIcon name="check" :size="15" :stroke-width="2.4" />
                        </template>
                        <template v-else>
                            <AppIcon name="check-double" :size="20" :stroke-width="1.8" />
                        </template>
                    </div>
                    <div v-if="chat.unread_count > 0" class="chat__unread__badge f faic fjcc">
                        {{ chat.unread_count }}
                    </div>
                </div>
            </div>
        </div>
    </AppButton>
</template>
