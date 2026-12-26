<script setup>
import { computed, ref } from 'vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import ChatItem from '@/features/chat/components/ChatItem.vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useMessageActions } from '@/features/chat/composables/useMessageActions.js'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import ChatForm from '@/features/chat/forms/ChatForm.vue'
import ChatMediaGallery from '@/features/chat/components/ChatMediaGallery.vue'
import { useChatNotificationSettingsStore } from '../stores/chatNotificationSettingsStore.js'
import { getChatNotificationMenuItems } from '../lib/chatNotificationMenu.js'
import { fetchChatHistory } from '../services/chatHistory.js'
import { useRouter } from 'vue-router'
import { useChatParticipantsStore } from '@/features/chat/stores/modules/participantsStore.js'
import { downloadChatHistoryHtml } from '@/features/chat/lib/chatHistoryExport.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'

const chatStore = useChatStore()
const { confirmClearChatHistory, confirmDeleteChat } = useMessageActions()
const participantsStore = useChatParticipantsStore()
const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()
const toastStore = useToastStore()
const menuStore = useContextMenuStore()
const notificationStore = useChatNotificationSettingsStore()
const router = useRouter()

const addChatView = ref(false)
const exportingChatId = ref(null)

const visibleChats = computed(() =>
    Array.isArray(chatStore.chats) ? chatStore.chats.filter((chat) => !chat.is_draft) : []
)
const hasChats = computed(() => visibleChats.value.length > 0)

function selectChat(chat) {
    if (!chat?.id) return
    return router.push({ name: 'chat', params: { chatId: String(chat.id) } })
}

function openChatForm(isGroup) {
    chatStore.addChatFormIsGroup(isGroup)
    modalStore.openModal(isGroup ? 'Создание беседы' : 'Новое сообщение', ChatForm, { isGroup })
    addChatView.value = false
}

async function exportChatHistory(chat) {
    if (!chat?.id || exportingChatId.value) return

    exportingChatId.value = chat.id
    try {
        const messages = await fetchChatHistory(chat.id)
        const fileName = downloadChatHistoryHtml({
            chat,
            messages,
            baseUrl: window.location.origin
        })
        toastStore.addToast({ message: `История чата сохранена в файл ${fileName}` })
    } catch (error) {
        errorModalStore.openErrorModal(
            'Ошибка экспорта',
            'Не удалось выгрузить историю чата',
            error?.message || 'Попробуйте повторить позже.'
        )
    } finally {
        exportingChatId.value = null
    }
}

const openChatProfile = (userId) => {
    if (!userId) return
    router.push({
        name: 'chat-profile',
        params: { userId }
    })
}

const handleChatContextMenu = async (event, chat) => {
    const menuItems = [
        {
            label: 'Открыть чат',
            action: () => selectChat(chat)
        },
        {
            label: 'Уведомления',
            children: () => getChatNotificationMenuItems(notificationStore, chat.id)
        },
        {
            label: 'Медиа чата',
            action: () => modalStore.openModal('Медиа чата', ChatMediaGallery, { chat, modalWidth: '720px' })
        },
        {
            label: 'Экспорт истории HTML',
            action: () => exportChatHistory(chat)
        },
        {
            label: 'Очистить историю',
            action: async () => {
                if (await confirmClearChatHistory(chat)) await selectChat(chat)
            }
        },
        {
            label: 'Удалить чат',
            action: () => confirmDeleteChat(chat)
        }
    ]

    // Добавить опцию открытия профиля для диалогов
    if (chat?.type === 'dialog') {
        try {
            const companionUserId = await participantsStore.fetchChatParticipants(chat.id)
            if (companionUserId) {
                menuItems.unshift({
                    label: 'Открыть профиль',
                    action: () => openChatProfile(companionUserId)
                })
            }
        } catch {
            // Silently fail if we can't get companion ID
        }
    }

    menuStore.showMenu(event, menuItems, chat)
}

</script>

<template>
    <div class="f fdc g12 u__s chat__list">
        <span
            v-if="chatStore.unreadChatsCount > 0"
            class="chat-list-unread-count f faic fjcc"
            :aria-label="`Непрочитанные чаты: ${chatStore.unreadChatsCount}`"
        >
            {{ chatStore.unreadChatsCount }}
        </span>

        <div v-if="hasChats" class="f fdc w-100 chat-list-scroll scrollbar--hidden">
            <div class="app-list-group">
                <div
                    v-for="chat in visibleChats"
                    :key="chat.id"
                    class="chat-list-row"
                    @contextmenu.prevent="handleChatContextMenu($event, chat)"
                >
                    <ChatItem :chat="chat" @select="selectChat" />
                </div>
            </div>
        </div>

        <AppLoading v-else-if="chatStore.isLoadingChats" text="Загрузка чатов" />
        <AppEmptyState
            v-else-if="chatStore.chatsError"
            title="Не удалось загрузить чаты"
            action-text="Повторить"
            @action-click="chatStore.fetchChats({ force: true })"
        />
        <AppEmptyState
            v-else
            icon="chat"
            title="Чатов пока нет"
            description="Создайте беседу или начните личный диалог с участником."
            class="chat-empty u__s h-100"
        />

        <AppDropdown
            v-model="addChatView"
            class="chat-create-dropdown"
            menu-class="chat-create-menu"
            menu-top="auto"
        >
            <template #header="{ isOpen }">
                <AppButton
                    type="button"
                    variant="secondary"
                    size="sm"
                    icon-only
                    :class="{ active: isOpen }"
                    :aria-expanded="isOpen"
                    aria-label="Создать чат"
                >
                    <AppIcon :name="isOpen ? 'cross' : 'chat-add'" :size="18" />
                </AppButton>
            </template>
            <AppButton
                variant="unstyled"
                class="content__menu__item f faic w-100"
                @click="openChatForm(1)"
            >
                <span class="content__menu__label">Групповой чат</span>
            </AppButton>
            <AppButton
                variant="unstyled"
                class="content__menu__item f faic w-100"
                @click="openChatForm(0)"
            >
                <span class="content__menu__label">Личное сообщение</span>
            </AppButton>
        </AppDropdown>
    </div>
</template>
