<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useMessageActions } from '@/features/chat/composables/useMessageActions.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useChatNotificationSettingsStore } from '@/features/chat/stores/chatNotificationSettingsStore.js'
import { useChatGlobalAudioStore } from '@/features/chat/stores/chatGlobalAudioStore.js'
import { downloadChatHistoryHtml } from '@/features/chat/lib/chatHistoryExport.js'
import ChatNotificationSettings from '@/features/chat/components/ChatNotificationSettings.vue'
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

const formatLastVisitForChat = (value) => {
    if (!value) return ''

    const date = new Date(String(value).replace(' ', 'T'))
    if (Number.isNaN(date.getTime())) return ''

    const now = new Date()
    const startOfDay = (target) =>
        new Date(target.getFullYear(), target.getMonth(), target.getDate())
    const msInDay = 24 * 60 * 60 * 1000
    const daysDiff = Math.floor((startOfDay(now) - startOfDay(date)) / msInDay)
    const timePart = date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })

    if (daysDiff <= 0) return `был(а) сегодня в ${timePart}`
    if (daysDiff === 1) return `был(а) вчера в ${timePart}`
    if (daysDiff === 2) return `был(а) позавчера в ${timePart}`

    return `был(а) ${date.toLocaleDateString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric'
    })}`
}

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

const openChatNotificationSettings = () => {
    if (!chatStore.currentChat?.id) return
    modalStore.openModal('Управление уведомлениями', ChatNotificationSettings, {
        chat: chatStore.currentChat,
        modalClass: 'modal-content--chat-notifications'
    })
}

const loadFullCurrentChatHistory = async () => {
    let guard = 0
    while (chatStore.currentChat?.id && chatStore.hasMoreMessages && guard < 80) {
        guard += 1
        const added = await chatStore.loadMessages({ direction: 'older', trim: false })
        if (!added) break
    }

    guard = 0
    while (chatStore.currentChat?.id && chatStore.hasMoreNewMessages && guard < 80) {
        guard += 1
        const added = await chatStore.loadMessages({ direction: 'newer', trim: false })
        if (!added) break
    }
}

const exportCurrentChatHistory = async () => {
    if (!chatStore.currentChat?.id || isExportingChatHistory.value) return

    isExportingChatHistory.value = true

    try {
        await loadFullCurrentChatHistory()
        const fileName = downloadChatHistoryHtml({
            chat: chatStore.currentChat,
            messages: chatStore.messages,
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

const chatMenuItems = computed(() => [
    {
        label: 'Управление уведомлениями',
        icon: 'bell',
        sublabel: chatNotificationStatus.value,
        action: openChatNotificationSettings
    },
    {
        label: isExportingChatHistory.value ? 'Готовим экспорт...' : 'Экспорт истории HTML',
        icon: 'download',
        disabled: isExportingChatHistory.value,
        action: exportCurrentChatHistory
    },
    {
        divider: true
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

const chatMenuOpen = ref(false)

const handleChatMenuAction = (item) => {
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
</script>

<template>
    <div class="chat__head f fdc g6 u__s">
        <div class="chat__head-main f fjcsb faic">
            <div class="f faic fjcc g12">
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
            <div class="f faic fjcc g12">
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
                <div class="f g12 faic">
                    <AppButton v-if="chatStore.currentChat.type === 'dialog' && chatStore.currentChat.permissions?.allow_messages !== false && !isSearchVisible && !isSelected.length"
                        type="button" variant="ghost" size="sm" icon-only aria-label="Аудиозвонок"
                        hint-u="Аудиозвонок" :disabled="preparingCall || calls.busy || !!calls.call || chatStore.isRecordingVoice || chatStore.isRequestingVoice"
                        @click="startCall('audio')">
                        <AppIcon name="call-audio" />
                    </AppButton>
                    <AppButton v-if="chatStore.currentChat.type === 'dialog' && chatStore.currentChat.permissions?.allow_messages !== false && !isSearchVisible && !isSelected.length"
                        type="button" variant="ghost" size="sm" icon-only aria-label="Видеозвонок"
                        hint-u="Видеозвонок" :disabled="preparingCall || calls.busy || !!calls.call || chatStore.isRecordingVoice || chatStore.isRequestingVoice"
                        @click="startCall('video')">
                        <AppIcon name="attach-video" />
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
                        minWidth: '260px'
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
                        <hr v-if="item.divider" class="content__menu__divider" />
                        <AppButton
                            v-else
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
                        </AppButton>
                    </template>
                </AppDropdown>
            </div>
        </div>
        <div id="chat-player-container" ref="chatPlayerContainerRef" />
    </div>
</template>
<style scoped>
.chat__options-anchor {
    width: auto;
}
</style>
