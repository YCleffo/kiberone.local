<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import ChatItem from '@/features/chat/components/ChatItem.vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import ChatForm from '@/features/chat/forms/ChatForm.vue'
import ChatNotificationSettings from '@/features/chat/components/ChatNotificationSettings.vue'
import { useRouter } from 'vue-router'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { downloadChatHistoryHtml } from '@/features/chat/lib/chatHistoryExport.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'

const chatStore = useChatStore()
const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()
const successModalStore = useSuccessModalStore()
const menuStore = useContextMenuStore()
const router = useRouter()

const addChatView = ref(false)
const addChatInputRef = ref(null)
const toggleButtonRef = ref(null)
const exportingChatId = ref(null)

const visibleChats = computed(() =>
    Array.isArray(chatStore.chats) ? chatStore.chats.filter((chat) => !chat.is_draft) : []
)
const hasChats = computed(() => visibleChats.value.length > 0)

const toggleAddChat = () => {
    addChatView.value = !addChatView.value
}

function selectChat(chat) {
    if (!chat?.id) return
    return router.push({ name: 'chat', params: { chatId: String(chat.id) } })
}

async function confirmClearChatHistory(chat) {
    if (!chat?.id) return

    await confirmAction({
        message: `Вы уверены, что хотите очистить историю чата "${chat?.name || 'чат'}"? Это действие необратимо.`,
        action: async () => {
            await selectChat(chat)
            await chatStore.setCurrentChat(chat)
            await chatStore.clearChatHistory()
        }
    })
}

async function confirmDeleteChat(chat) {
    if (!chat?.id) return

    await confirmAction({
        message: `Вы уверены, что хотите удалить чат "${chat?.name || 'чат'}"? Это действие необратимо, вместе с историей сообщений.`,
        action: async () => {
            await chatStore.deleteChat(chat.id)
        }
    })
}

function openChatForm(isGroup) {
    chatStore.addChatFormIsGroup(isGroup)
    modalStore.openModal(isGroup ? 'Создание беседы' : 'Новое сообщение', ChatForm, { isGroup })
    addChatView.value = false
}

function openChatNotificationSettings(chat) {
    if (!chat?.id) return
    modalStore.openModal('Управление уведомлениями', ChatNotificationSettings, {
        chat,
        modalClass: 'modal-content--chat-notifications'
    })
}

async function loadFullHistoryForChat(chat) {
    if (!chat?.id) return

    if (String(chatStore.currentChat?.id || '') !== String(chat.id)) {
        await chatStore.setCurrentChat(chat)
        await nextTick()
    }

    let guard = 0
    while (chatStore.currentChat?.id && chatStore.hasMoreMessages && guard < 80) {
        guard += 1
        const added = await chatStore.loadMessages({ direction: 'older', trim: false })
        if (!added) break
        await nextTick()
    }

    guard = 0
    while (chatStore.currentChat?.id && chatStore.hasMoreNewMessages && guard < 80) {
        guard += 1
        const added = await chatStore.loadMessages({ direction: 'newer', trim: false })
        if (!added) break
        await nextTick()
    }
}

async function exportChatHistory(chat) {
    if (!chat?.id || exportingChatId.value) return

    exportingChatId.value = chat.id
    try {
        await loadFullHistoryForChat(chat)
        const fileName = downloadChatHistoryHtml({
            chat: chatStore.currentChat || chat,
            messages: chatStore.messages,
            baseUrl: window.location.origin
        })
        successModalStore.opensuccessModal(
            'Экспорт готов',
            `История чата сохранена в файл ${fileName}`
        )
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
            label: 'Управление уведомлениями',
            action: () => openChatNotificationSettings(chat)
        },
        {
            label: 'Экспорт истории HTML',
            action: () => exportChatHistory(chat)
        },
        {
            label: 'Очистить историю',
            action: () => confirmClearChatHistory(chat)
        },
        {
            label: 'Удалить чат',
            action: () => confirmDeleteChat(chat)
        }
    ]

    // Добавить опцию открытия профиля для диалогов
    if (chat?.type === 'dialog') {
        try {
            const response = await api.get(apiConfig.companion, {
                params: { id: chat.id, userId: chatStore.chatAuthUserId || chatStore.currentUser }
            })
            const companionUserId = response.data?.id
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

const onClickOutside = (event) => {
    const clickedOutsideForm =
        addChatInputRef.value && !addChatInputRef.value.contains(event.target)
    const clickedOutsideButton =
        toggleButtonRef.value && !toggleButtonRef.value.$el.contains(event.target)
    if (clickedOutsideForm && clickedOutsideButton) {
        addChatView.value = false
    }
}

onMounted(() => {
    document.addEventListener('click', onClickOutside)
})

onBeforeUnmount(() => {
    document.removeEventListener('click', onClickOutside)
})
</script>

<template>
    <div class="f fdc g12 u__s chat__list">
        <div class="f fjcsb faic relative">
            <h1 class="chat-list-title f faic g6">
                Чаты
                <span
                    v-if="chatStore.unreadChatsCount > 0"
                    class="chat-list-unread-count f faic fjcc"
                >
                    {{ chatStore.unreadChatsCount }}
                </span>
            </h1>
            <AppButton
                variant="secondary"
                size="sm"
                icon-only
                ref="toggleButtonRef"
                :class="{ active: addChatView }"
                :aria-expanded="addChatView"
                aria-label="Создать чат"
                @click="toggleAddChat"
            >
                <AppIcon :name="addChatView ? 'cross' : 'chat-add'" />
            </AppButton>
            <transition name="move__bottom">
                <div
                    v-if="addChatView"
                    ref="addChatInputRef"
                    class="add__chat__input f fdc"
                >
                    <button
                        type="button"
                        class="content__menu__item f faic w-100"
                        @click="openChatForm(1)"
                    >
                        <span class="content__menu__label">Групповой чат</span>
                    </button>
                    <button
                        type="button"
                        class="content__menu__item f faic w-100"
                        @click="openChatForm(0)"
                    >
                        <span class="content__menu__label">Личное сообщение</span>
                    </button>
                </div>
            </transition>
        </div>

        <div v-if="hasChats" class="f fdc g6 w-100 chat-list-scroll scrollbar">
            <div
                v-for="chat in visibleChats"
                :key="chat.id"
                @contextmenu.prevent="handleChatContextMenu($event, chat)"
            >
                <ChatItem :chat="chat" @select="selectChat" />
            </div>
        </div>

        <AppEmptyState v-else icon="chat" title="Чатов пока нет" class="chat-empty u__s h-100" />
    </div>
</template>
