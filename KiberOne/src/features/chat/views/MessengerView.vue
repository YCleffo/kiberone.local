<script setup>
import ChatList from '@/features/chat/components/ChatList.vue'
import ChatView from '@/features/chat/components/ChatView.vue'
import { useChatPolling } from '@/features/chat/composables/useChatPolling.js'
import { useContainerWidth } from '@/shared/lib/composables/useContainerWidth.js'
import { computed, onMounted, watch } from 'vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useRoute, useRouter } from 'vue-router'
import { fetchChatUserProfile } from '@/features/chat/services/chatApi.js'
import { openDirectChat } from '@/features/chat/lib/openDirectChat.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'

const { container, width } = useContainerWidth()
const isMobileTrue = computed(() => width.value <= 1040)
const chatStore = useChatStore()
const currentChat = computed(() => chatStore.currentChat)
const route = useRoute()
const router = useRouter()
const errorModalStore = useErrorModalStore()
const activeChatId = computed(() => {
    const chat = currentChat.value
    return chat && !chat.is_draft && String(chat.id) === String(route.params.chatId)
        ? chat.id
        : null
})
const { connectionInterrupted } = useChatPolling(chatStore, activeChatId)

const syncChatFromRoute = () => {
    if (route.query.to) return
    const routeChatId = route.params.chatId ? String(route.params.chatId) : ''

    if (!routeChatId) {
        if (chatStore.currentChat?.is_draft) {
            return
        }
        if (chatStore.currentChat) {
            chatStore.resetChat()
        }
        return
    }

    if (String(chatStore.currentChat?.id || '') === routeChatId) {
        return
    }

    const chat = chatStore.chats.find((item) => String(item.id) === routeChatId)
    if (chat) {
        void chatStore.setCurrentChat(chat)
    } else if (routeChatId.startsWith('draft_')) {
        void router.replace({ name: 'chat' })
    } else if (chatStore.currentChat) {
        chatStore.resetChat()
    }
}

watch(
    () => route.query.to,
    async (value, _, onCleanup) => {
        if (value === undefined) return
        const userId = Number(value)
        if (!Number.isSafeInteger(userId) || userId <= 0) {
            await router.replace({ name: 'chat' })
            return
        }
        let cancelled = false
        const controller = new AbortController()
        onCleanup(() => {
            cancelled = true
            controller.abort()
        })
        try {
            const [response] = await Promise.all([
                fetchChatUserProfile(userId, { signal: controller.signal }),
                chatStore.fetchChats()
            ])
            if (cancelled) return
            const profile = response.data?.profile || response.data?.data?.profile
            if (Number(profile?.id) !== userId) throw new Error('Профиль не найден')
            await openDirectChat(chatStore, router, profile, { replace: true })
        } catch {
            if (cancelled) return
            await router.replace({ name: 'chat' })
            errorModalStore.openErrorModal('Не удалось открыть диалог.')
        }
    },
    { immediate: true }
)

onMounted(() => {
    syncChatFromRoute()
    if (!route.query.to && !chatStore.chats.length) void chatStore.fetchChats()
})

watch(() => [route.params.chatId, route.query.to, chatStore.chats], syncChatFromRoute)
</script>
<template>
    <div ref="container" class="messenger-layout f fdc">
        <p v-if="connectionInterrupted" class="chat-connection-notice" role="status">
            Чат временно не обновляется. Повторим попытку автоматически.
        </p>
        <div class="chat__view">
            <template v-if="isMobileTrue">
                <ChatList v-if="!currentChat" />
                <ChatView v-else :is-mobile-true="isMobileTrue" />
            </template>
            <template v-else>
                <ChatList />
                <ChatView :is-mobile-true="isMobileTrue" />
            </template>
        </div>
    </div>
</template>
<style scoped>
.messenger-layout {
    flex: 1 1 auto;
    width: 100%;
    height: 100%;
    min-width: 0;
    min-height: 0;
    container: messenger-content / inline-size;
}

.chat-connection-notice {
    margin: 0 0 var(--padding-6);
    padding: var(--padding-6) var(--padding-12);
    color: var(--status-warning-text);
    background: var(--surface-primary);
}

</style>
<style src="../styles/chat.css"></style>
