<script setup>
import ChatList from '@/features/chat/components/ChatList.vue'
import ChatView from '@/features/chat/components/ChatView.vue'
import { useChatPolling } from '@/features/chat/composables/useChatPolling.js'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'
import { computed, onMounted, watch } from 'vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useRoute, useRouter } from 'vue-router'

const { width } = useWindowSize()
const isMobileTrue = computed(() => width.value <= 1040)
const chatStore = useChatStore()
const currentChat = computed(() => chatStore.currentChat)
const modalStore = useModalStore()
const isMenuOpenRight = computed(() => modalStore.isMenuOpenRight)
const route = useRoute()
const router = useRouter()
const activeChatId = computed(() => {
    const chat = currentChat.value
    return chat && !chat.is_draft && String(chat.id) === String(route.params.chatId)
        ? chat.id
        : null
})
const { connectionInterrupted } = useChatPolling(chatStore, activeChatId)

const syncChatFromRoute = () => {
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

onMounted(() => {
    syncChatFromRoute()
    if (!chatStore.chats.length) void chatStore.fetchChats()
})

watch(() => [route.params.chatId, chatStore.chats], syncChatFromRoute)
</script>
<template>
    <div class="messenger-layout">
        <p v-if="connectionInterrupted" class="chat-connection-notice" role="status">
            Чат временно не обновляется. Повторим попытку автоматически.
        </p>
        <div class="chat__view" :class="{ open: isMenuOpenRight, 'has-current-chat': currentChat }">
            <template v-if="isMobileTrue">
                <ChatList v-if="!currentChat" />
                <ChatView v-else />
            </template>
            <template v-else>
                <ChatList />
                <ChatView />
            </template>
        </div>
    </div>
</template>
<style scoped>
.messenger-layout {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    width: 100%;
    height: 100%;
    min-width: 0;
    min-height: 0;
}

.chat-connection-notice {
    margin: 0 0 var(--padding-6);
    padding: var(--padding-6) var(--padding-12);
    color: var(--status-warning-text);
    background: var(--surface-primary);
}

@media (max-width: 768px) {
    .messenger-layout {
        height: auto;
        max-height: 100%;
        flex: 1 1 auto;
        min-height: 0;
    }
}

@media (max-width: 1440px) {
    .chat__view.open.has-current-chat {
        grid-template-columns: minmax(0, 1fr);
    }

    .chat__view.open .chat__window {
        width: 100%;
        height: 100%;
    }

    .chat__view.open.has-current-chat .chat__list {
        display: none;
    }
}
</style>
<style src="../styles/chat.css"></style>
