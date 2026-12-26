<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { formatLastVisitSentence } from '@/shared/lib/dateHelpers.js'
import { useRouter } from 'vue-router'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useMessageActions } from '@/features/chat/composables/useMessageActions.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useChatNotificationSettingsStore } from '@/features/chat/stores/chatNotificationSettingsStore.js'
import { useChatGlobalAudioStore } from '@/features/chat/stores/chatGlobalAudioStore.js'
import { downloadChatHistoryHtml } from '@/features/chat/lib/chatHistoryExport.js'
import ChatMediaGallery from '@/features/chat/components/ChatMediaGallery.vue'
import { getChatNotificationMenuItems } from '../lib/chatNotificationMenu.js'
import { fetchChatHistory } from '../services/chatHistory.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppSearchBar from '@/shared/ui/navigation/controls/AppSearchBar.vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import ChatIdentityHeader from '@/features/chat/components/ChatIdentityHeader.vue'
import { useCallStore } from '../stores/callStore.js'

defineProps({
    isMobileTrue: {
        type: Boolean,
        default: false
    },
    isSearchVisible: {
        type: Boolean,
        default: false
    },
    searchQuery: {
        type: String,
        default: ''
    },
    searchStatusText: {
        type: String,
        default: ''
    },
    searchResultsCount: {
        type: Number,
        default: 0
    }
})

const emit = defineEmits([
    'update:isSearchVisible',
    'update:searchQuery',
    'toggle-search',
    'go-to-search-result',
    'come-back'
])

const router = useRouter()
const chatStore = useChatStore()
const calls = useCallStore()
const { confirmClearChatHistory, confirmDeleteChat } = useMessageActions()
const modalStore = useModalStore()
const toastStore = useToastStore()
const errorModalStore = useErrorModalStore()
const chatNotificationSettingsStore = useChatNotificationSettingsStore()
const globalAudioStore = useChatGlobalAudioStore()

const isExportingChatHistory = ref(false)
const chatPlayerContainerRef = ref(null)
const preparingCall = ref(false)

const startCall = async (kind) => {
    if (preparingCall.value || calls.busy || calls.call) return
    preparingCall.value = true
    try {
        let id = chatStore.currentChat?.id
        if (chatStore.currentChat?.is_draft || String(id).startsWith('draft_')) {
            id = await chatStore.promoteDraftChatIfNeeded(id)
            await router.replace({ name: 'chat', params: { chatId: String(id) } })
        }
        if (id) await calls.start(id, kind)
    } catch (error) {
        errorModalStore.openErrorModal(error.message || 'Не удалось открыть звонок.')
    } finally { preparingCall.value = false }
}

const isSelected = computed(() => chatStore.getSelectedMessages)

const chatNotificationStatus = computed(() => {
    const chatId = chatStore.currentChat?.id
    return chatId ? chatNotificationSettingsStore.getStatusLabel(chatId) : ''
})

const chatProfileTargetId = computed(() => {
    if (chatStore.currentChat?.type !== 'dialog') return null
    const id = Number(chatStore.companionId || 0)
    return Number.isFinite(id) && id > 0 ? id : null
})

const companionLastVisit = computed(() => {
    if (chatStore.currentChat?.permissions?.show_online_status === false) return null
    const userId = chatStore.companionId
    if (!userId || !chatStore.usersLastVisit) return null
    return chatStore.usersLastVisit[userId] || null
})

const openCurrentChatProfile = () => {
    const userId = chatProfileTargetId.value
    if (!userId) return

    router.push({
        name: 'chat-profile',
        params: { userId },
        query: chatStore.currentChat?.id ? { fromChat: chatStore.currentChat.id } : {}
    })
}

const formatLastVisitForChat = (value) => formatLastVisitSentence(value, { pastWithTime: false })

const resetSelection = () => {
    chatStore.resetSelection()
}

const deleteMessages = async () => {
    const selectedMessages = isSelected.value
    if (selectedMessages.length === 0) {
        errorModalStore.openErrorModal(
            'Удаление невозможно',
            'Нет выбранных сообщений',
            'Выделите хотя бы одно сообщение для удаления.'
        )
        return
    }

    const chatId = chatStore.currentChat?.id
    await confirmAction({
        title: 'Удалить выбранные сообщения?',
        variant: 'danger',
        confirmText: 'Удалить',
        message: `Удалить ${selectedMessages.length} сообщений? Это действие необратимо.`,
        action: async () => {
            if (chatStore.currentChat?.id !== chatId) return false
            const idsToDelete = selectedMessages.map((m) => m.id)
            const result = await chatStore.deleteMessages(idsToDelete)

            if (result.success) {
                return result
            } else {
                errorModalStore.openErrorModal(
                    'Ошибка удаления',
                    'Не удалось удалить сообщения',
                    'Попробуйте повторить позже.'
                )
                return false
            }
        },
        successTitle: 'Готово',
        successMessage: 'Выделенные сообщения удалены.'
    })
}

const openChatMedia = () => {
    modalStore.openModal('Медиа чата', ChatMediaGallery, {
        chat: chatStore.currentChat,
        modalWidth: '720px',
        modalClass: 'modal-content--chat-media'
    })
}

const exportCurrentChatHistory = async () => {
    if (!chatStore.currentChat?.id || isExportingChatHistory.value) return

    isExportingChatHistory.value = true

    try {
        const chat = chatStore.currentChat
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
        isExportingChatHistory.value = false
    }
}

const deleteHistory = () => confirmClearChatHistory(chatStore.currentChat)

const deleteChat = async () => {
    const chat = chatStore.currentChat
    if (await confirmDeleteChat(chat)) {
        if (!chatStore.currentChat || chatStore.currentChat.id === chat?.id) emit('come-back')
    }
}

const chatMenuOpen = ref(false)
const chatMenuLevel = ref('main')
watch(chatMenuOpen, (open) => { if (!open) chatMenuLevel.value = 'main' })
watch(() => chatStore.currentChat?.id, () => {
    chatMenuOpen.value = false
    chatMenuLevel.value = 'main'
})

const chatMenuItems = computed(() => chatMenuLevel.value === 'notifications' ? [
    { label: 'Назад', icon: 'back-arrow', back: true },
    ...getChatNotificationMenuItems(chatNotificationSettingsStore, chatStore.currentChat?.id)
] : [
    {
        label: 'Уведомления',
        icon: 'bell',
        sublabel: chatNotificationStatus.value || 'Нет',
        children: true
    },
    {
        label: isExportingChatHistory.value ? 'Готовим экспорт...' : 'Экспорт истории HTML',
        icon: 'download',
        disabled: isExportingChatHistory.value,
        action: exportCurrentChatHistory
    },
    {
        label: 'Очистить историю',
        icon: 'clock-off',
        danger: true,
        action: deleteHistory
    },
    {
        label: 'Удалить чат',
        icon: 'trash',
        danger: true,
        action: deleteChat
    }
])

const handleChatMenuAction = (item) => {
    if (item.children || item.back) {
        chatMenuLevel.value = item.back ? 'main' : 'notifications'
        return
    }
    chatMenuOpen.value = false
    if (item?.action) item.action()
}

const handleSearchInput = (event) => {
    emit('update:searchQuery', event.target.value)
}

const handleSearchKeydown = (event) => {
    if (event.key === 'Enter') {
        event.preventDefault()
        emit('go-to-search-result', 1)
    }
}

onMounted(() => {
    globalAudioStore.setTeleportTarget(
        chatPlayerContainerRef.value ? '#chat-player-container' : 'body'
    )
})

onBeforeUnmount(() => {
    if (globalAudioStore.teleportTarget === '#chat-player-container') {
        globalAudioStore.setTeleportTarget('body')
    }
})
</script>

<template>
    <div id="chat-player-container" ref="chatPlayerContainerRef" class="chat__head f fdc g6 u__s">
        <div class="chat__head-main f fjcsb faic">
            <div class="f faic fjcc g6">
                <AppButton
                    v-if="isMobileTrue"
                    type="button"
                    variant="ghost"
                    size="sm"
                    icon-only
                    aria-label="Вернуться к списку чатов"
                    @click="$emit('come-back')"
                >
                    <AppIcon name="back-arrow" />
                </AppButton>
                <ChatIdentityHeader
                    v-if="chatStore.currentChat.type === 'dialog'"
                    direction="row"
                    :is-interactive="!!chatProfileTargetId"
                    :avatar-src="chatStore.currentChat?.icon"
                    :show-presence="true"
                    :is-online="companionLastVisit?.is_online"
                    :name="chatStore.currentChat.name"
                    class="chat-profile-open titles__chat"
                    hint-u="Открыть профиль"
                    aria-label="Открыть профиль участника"
                    @click="openCurrentChatProfile"
                >
                    <template
                        v-if="companionLastVisit?.last_visit || companionLastVisit?.is_online"
                        #subtitle
                    >
                        <span v-if="companionLastVisit?.is_online">В сети</span>
                        <span v-else>{{
                            formatLastVisitForChat(companionLastVisit?.last_visit) ||
                            'был(а) недавно'
                        }}</span>
                    </template>
                </ChatIdentityHeader>
                <div v-else>
                    <b>{{ chatStore.currentChat.name }}</b>
                </div>
            </div>
            <div class="chat-header-actions f faic fjcc g6">
                <transition name="k-fade">
                    <AppButton
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="message__select__reset f faic fjcc g6"
                        aria-label="Снять выделение сообщений"
                        title="Снять выделение сообщений"
                        @click="resetSelection"
                        v-if="isSelected.length > 0"
                    >
                        <p>{{ isSelected.length }}</p>
                        <AppIcon name="cross" />
                    </AppButton>
                </transition>
                <transition name="k-fade">
                    <AppButton
                        type="button"
                        variant="ghost"
                        size="sm"
                        icon-only
                        aria-label="Удалить выбранные сообщения"
                        v-if="isSelected.length > 0"
                        @click="deleteMessages"
                    >
                        <AppIcon name="trash" />
                    </AppButton>
                </transition>
                <div class="f g6 faic">
                    <AppButton v-if="chatStore.currentChat.type === 'dialog' && chatStore.currentChat.permissions?.allow_calls !== false && !isSearchVisible && !isSelected.length"
                        type="button" variant="ghost" size="sm" icon-only aria-label="Аудиозвонок"
                        hint-u="Аудиозвонок" :disabled="preparingCall || calls.busy || !!calls.call || chatStore.isRecordingVoice || chatStore.isRequestingVoice"
                        @click="startCall('audio')">
                        <AppIcon name="call-audio" />
                    </AppButton>
                    <AppButton v-if="chatStore.currentChat.type === 'dialog' && chatStore.currentChat.permissions?.allow_calls !== false && !isSearchVisible && !isSelected.length"
                        type="button" variant="ghost" size="sm" icon-only aria-label="Видеозвонок"
                        hint-u="Видеозвонок" :disabled="preparingCall || calls.busy || !!calls.call || chatStore.isRecordingVoice || chatStore.isRequestingVoice"
                        @click="startCall('video')">
                        <AppIcon name="attach-video" />
                    </AppButton>
                    <AppButton v-if="!isSearchVisible && !isSelected.length" type="button"
                        variant="ghost" size="sm" icon-only aria-label="Медиа чата"
                        hint-u="Медиа чата" @click="openChatMedia">
                        <AppIcon name="attach-image" :size="17" />
                    </AppButton>
                    <transition name="k-fade">
                        <div class="chat__search" v-if="isSearchVisible">
                            <AppSearchBar
                                id="chat-message-search"
                                :model-value="searchQuery"
                                name="chat_message_search"
                                placeholder="Поиск сообщений и файлов"
                                aria-label="Поиск сообщений и файлов"
                                :clearable="false"
                                :icon-size="16"
                                container-class="chat__search-bar"
                                input-class="chat__search-input"
                                @input="handleSearchInput"
                                @keydown="handleSearchKeydown"
                            >
                                <template #actions>
                                    <span class="chat__search__status">{{ searchStatusText }}</span>
                                    <AppButton
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        icon-only
                                        class="chat__search__nav chat__search__nav--up"
                                        :disabled="!searchResultsCount"
                                        @click="$emit('go-to-search-result', -1)"
                                    >
                                        <AppIcon name="arrow-down" :size="16" />
                                    </AppButton>
                                    <AppButton
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        icon-only
                                        class="chat__search__nav"
                                        :disabled="!searchResultsCount"
                                        @click="$emit('go-to-search-result', 1)"
                                    >
                                        <AppIcon name="arrow-down" :size="16" />
                                    </AppButton>
                                </template>
                            </AppSearchBar>
                        </div>
                    </transition>
                    <AppButton
                        type="button"
                        variant="ghost"
                        size="sm"
                        icon-only
                        :aria-label="isSearchVisible ? 'Закрыть поиск' : 'Открыть поиск'"
                        @click="$emit('toggle-search')"
                    >
                        <AppIcon v-if="isSearchVisible" name="search-close" />
                        <AppIcon v-else name="search" />
                    </AppButton>
                </div>
                <AppDropdown
                    v-model="chatMenuOpen"
                    class="chat__options-anchor"
                    menu-class="chat__options"
                    :menu-style="{
                        left: 'auto',
                        right: '0',
                        width: 'max-content',
                        minWidth: '190px'
                    }"
                >
                    <template #header="{ isOpen }">
                        <AppButton
                            type="button"
                            variant="ghost"
                            size="sm"
                            icon-only
                            aria-label="Открыть действия чата"
                            :aria-expanded="isOpen"
                            title="Действия чата"
                        >
                            <AppIcon name="menu-dots" :size="20" />
                        </AppButton>
                    </template>
                    <template v-for="(item, index) in chatMenuItems" :key="index">
                        <AppButton
                            type="button"
                            variant="unstyled"
                            class="content__menu__item f faic w-100"
                            :class="{
                                'content__menu__item--danger': item.danger,
                                'content__menu__item--with-sublabel': Boolean(item.sublabel),
                                'is-disabled': item.disabled
                            }"
                            :disabled="item.disabled"
                            @click="handleChatMenuAction(item)"
                        >
                            <AppIcon :name="item.icon" :size="15" />
                            <span class="content__menu__content">
                                <span class="content__menu__label">{{ item.label }}</span>
                                <small v-if="item.sublabel" class="content__menu__sublabel">{{
                                    item.sublabel
                                }}</small>
                            </span>
                            <AppIcon v-if="item.children" name="arrow-down" :size="14" class="chat-menu-arrow" />
                        </AppButton>
                    </template>
                </AppDropdown>
            </div>
        </div>
    </div>
</template>
<style scoped>
.chat-menu-arrow { transform: rotate(-90deg); margin-left: auto; }
.chat__options-anchor {
    width: auto;
}
</style>
