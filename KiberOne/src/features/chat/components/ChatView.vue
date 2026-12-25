<script setup>
import MessageInput from '@/features/chat/components/MessageInput.vue'
import { ref, onMounted, watch, onBeforeUnmount, nextTick, computed } from 'vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import ChatForm from '@/features/chat/forms/ChatForm.vue'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'
import { getMediaFileName } from '@/shared/media/fileHelpers.js'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import ChatHeader from './ChatHeader.vue'
import MessageList from './MessageList.vue'

const { width } = useWindowSize()
const isMobileTrue = computed(() => width.value <= 1040)
const errorModalStore = useErrorModalStore()
const confirmApi = useConfirm()
const modalStore = useModalStore()
const chatStore = useChatStore()
const route = useRoute()
const router = useRouter()

const isDragOver = ref(false)
let dragCounter = 0

const isSearchVisible = ref(false)
const searchQuery = ref('')
const mediaSearchResults = ref([])
const isSearchLoading = ref(false)
const isSearchIndexing = ref(false)
const activeSearchMessageId = ref(null)
let searchTimer = null
let searchGeneration = 0
let historyIndexRun = null

const messageListRef = ref(null)
const messageInputRef = ref(null)
const composerRef = ref(null)
const composerHeight = ref(0)
let composerObserver
const canSendMessages = computed(() => chatStore.currentChat?.permissions?.allow_messages !== false)

const pendingInitialScrollChatId = ref(null)
const pendingInitialScrollSawLoading = ref(false)

const normalizedSearchQuery = computed(() => searchQuery.value.trim().toLocaleLowerCase('ru-RU'))

const loadedSearchResults = computed(() => {
    const query = normalizedSearchQuery.value
    if (!query) return []

    return chatStore.messages
        .filter((message) => {
            const text = String(message.text || '').toLocaleLowerCase('ru-RU')
            const fileName = getFileName(message.media_url).toLocaleLowerCase('ru-RU')
            return text.includes(query) || fileName.includes(query)
        })
        .map((message) => ({
            message_id: Number(message.id),
            chat_id: Number(message.chat_id),
            created_at: message.created_at || message.date || null,
            preview: String(message.text || '').trim() || getFileName(message.media_url) || 'Файл',
            source: 'loaded',
            loaded: true
        }))
})

const searchResults = computed(() => {
    const byId = new Map()

    loadedSearchResults.value.forEach((result) => {
        if (Number.isFinite(result.message_id)) {
            byId.set(String(result.message_id), result)
        }
    })

    mediaSearchResults.value.forEach((result) => {
        const messageId = Number(result.message_id)
        if (!Number.isFinite(messageId)) return

        if (!byId.has(String(messageId))) {
            byId.set(String(messageId), {
                message_id: messageId,
                chat_id: Number(result.chat_id),
                created_at: result.created_at || null,
                preview: result.original_name || 'Файл',
                source: 'media',
                loaded: false
            })
        }
    })

    return Array.from(byId.values()).sort((a, b) => Number(a.message_id) - Number(b.message_id))
})

const searchResultIds = computed(() => {
    return new Set(searchResults.value.map((result) => Number(result.message_id)))
})

const searchResultsCount = computed(() => searchResults.value.length)
const currentSearchIndex = computed(() =>
    searchResults.value.findIndex((result) => result.message_id === activeSearchMessageId.value)
)
const activeSearchResult = computed(() => {
    if (currentSearchIndex.value < 0) return null
    return searchResults.value[currentSearchIndex.value] || null
})

const searchStatusText = computed(() => {
    if (!normalizedSearchQuery.value) return ''
    if (isSearchLoading.value) return '...'
    if (!searchResultsCount.value) return isSearchIndexing.value ? '0/...' : '0/0'
    const visibleIndex = currentSearchIndex.value >= 0 ? currentSearchIndex.value + 1 : 0
    return `${visibleIndex}/${searchResultsCount.value}${isSearchIndexing.value ? '+' : ''}`
})

const wait = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms))

function indexLoadedHistoryForSearch(generation) {
    if (!normalizedSearchQuery.value || generation !== searchGeneration) return Promise.resolve()
    if (historyIndexRun?.generation === generation) return historyIndexRun.promise
    if (!chatStore.hasMoreMessages && !chatStore.hasMoreNewMessages) return Promise.resolve()

    const run = { generation, promise: null }
    historyIndexRun = run
    isSearchIndexing.value = true
    if (chatStore.hasMoreNewMessages) messageListRef.value?.pauseBottomPin()

    run.promise = (async () => {
        while (generation === searchGeneration && normalizedSearchQuery.value) {
            if (chatStore.isLoadingMessages) {
                await wait(40)
                continue
            }
            const direction = chatStore.hasMoreMessages ? 'older' : chatStore.hasMoreNewMessages ? 'newer' : null
            if (!direction) break
            const added = await chatStore.loadMessages({ direction, trim: false })
            const hasMore = direction === 'older' ? chatStore.hasMoreMessages : chatStore.hasMoreNewMessages
            if (!added && hasMore) break
            await nextTick()
            await wait(30)
        }
    })().finally(() => {
        if (historyIndexRun === run) historyIndexRun = null
        if (generation === searchGeneration) isSearchIndexing.value = false
    })
    return run.promise
}

async function runChatSearch(generation) {
    const query = searchQuery.value.trim()
    if (!query || !chatStore.currentChat?.id) {
        mediaSearchResults.value = []
        activeSearchMessageId.value = null
        isSearchLoading.value = false
        isSearchIndexing.value = false
        return
    }

    isSearchLoading.value = true
    try {
        const results = await chatStore.searchChatMedia(query, 200)
        if (generation !== searchGeneration) return
        mediaSearchResults.value = results
        void indexLoadedHistoryForSearch(generation)
    } finally {
        if (generation === searchGeneration) {
            isSearchLoading.value = false
        }
    }
}

function scheduleChatSearch() {
    searchGeneration += 1
    const generation = searchGeneration
    activeSearchMessageId.value = null
    mediaSearchResults.value = []
    isSearchIndexing.value = false

    clearTimeout(searchTimer)
    if (!searchQuery.value.trim()) {
        mediaSearchResults.value = []
        activeSearchMessageId.value = null
        isSearchLoading.value = false
        isSearchIndexing.value = false
        return
    }

    searchTimer = window.setTimeout(() => {
        void runChatSearch(generation)
    }, 250)
}

async function goToSearchResult(step = 1) {
    if (!normalizedSearchQuery.value) return
    const generation = searchGeneration

    if (!searchResults.value.length && (chatStore.hasMoreMessages || chatStore.hasMoreNewMessages)) {
        await indexLoadedHistoryForSearch(generation)
    }
    if (generation !== searchGeneration) return

    const results = searchResults.value
    if (!results.length) return
    const current = currentSearchIndex.value
    const nextIndex = current < 0
        ? (step < 0 ? results.length - 1 : 0)
        : (current + step + results.length) % results.length
    const messageId = results[nextIndex].message_id
    activeSearchMessageId.value = messageId

    // A media match can be found before text indexing has loaded its page.
    // Wait for that index to finish rather than replacing a window being paginated.
    if (isSearchIndexing.value && !chatStore.messages.some((message) => Number(message.id) === messageId)) {
        await indexLoadedHistoryForSearch(generation)
    }
    if (generation !== searchGeneration || activeSearchMessageId.value !== messageId) return
    await messageListRef.value?.scrollToMessage(messageId, { loadIfMissing: true })
}

function isEditableTarget(target) {
    if (!target || !(target instanceof HTMLElement)) return false
    return Boolean(
        target.closest('input, textarea, select, [contenteditable="true"], [contenteditable=""]')
    )
}

function closeActiveChatLikeEscape() {
    if (chatStore.replyToMessage) {
        chatStore.clearReplyToMessage()
    } else if (chatStore.editingMessage) {
        messageInputRef.value?.cancelEdit?.()
    } else if (chatStore.getSelectedMessages.length > 0) {
        chatStore.resetSelection()
    } else {
        closeActiveChatRoute()
    }
}

function closeActiveChatRoute() {
    if (route.name === 'chat' && route.params.chatId) {
        router.replace({ path: '/chat' })
        return
    }

    chatStore.resetChat()
}

function handleKeydown(e) {
    if (
        modalStore.isPreviewVisible ||
        modalStore.isModalVisible ||
        confirmApi?.state?.isOpen ||
        errorModalStore?.isErrorModalVisible
    ) {
        return
    }

    const isBackAction = e.key === 'Backspace' || (e.key === 'ArrowLeft' && (e.altKey || e.metaKey))

    if (e.key === 'Escape' || (isBackAction && !isEditableTarget(e.target))) {
        e.preventDefault()
        closeActiveChatLikeEscape()
    }
}

function getFileName(url) {
    return getMediaFileName(url)
}

const comeBack = () => {
    closeActiveChatRoute()
}

const sendToMessage = async () => {
    chatStore.clearReplyToMessage()
    messageListRef.value?.scrollToBottom()
}

const measureComposer = () => {
    const element = composerRef.value
    composerHeight.value = element
        ? Math.ceil(element.getBoundingClientRect().height / (element.currentCSSZoom || 1))
        : 0
}

watch(composerRef, (element) => {
    composerObserver?.disconnect()
    measureComposer()
    if (element && typeof ResizeObserver !== 'undefined') {
        composerObserver = new ResizeObserver(measureComposer)
        composerObserver.observe(element)
    }
}, { flush: 'post' })
onBeforeUnmount(() => composerObserver?.disconnect())

const openCreateChat = () => {
    chatStore.addChatFormIsGroup(0)
    modalStore.openModal('Новое сообщение', ChatForm, { isGroup: false })
}

function focusMessageInput() {
    nextTick(() => messageInputRef.value?.focusEditor?.())
}

function replyToMessage(message) {
    if (!message || !canSendMessages.value || message._pending || message._failed) return
    if (chatStore.editingMessage) messageInputRef.value?.cancelEdit?.()
    chatStore.setReplyToMessage(message)
    focusMessageInput()
}

// Drag & Drop
const onWindowDragEnter = (e) => {
    if (!e.dataTransfer?.types?.includes('Files')) return
    dragCounter++
    isDragOver.value = true
}

const onWindowDragLeave = () => {
    dragCounter--
    if (dragCounter <= 0) {
        dragCounter = 0
        isDragOver.value = false
    }
}

const onWindowDragOver = (e) => {
    e.preventDefault()
}

const onWindowDrop = (e) => {
    e.preventDefault()
    dragCounter = 0
    isDragOver.value = false
    const files = e.dataTransfer?.files
    if (files && files.length > 0) {
        messageInputRef.value?.handleFilesDropped(files)
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeydown)
    window.addEventListener('dragenter', onWindowDragEnter)
    window.addEventListener('dragleave', onWindowDragLeave)
    window.addEventListener('dragover', onWindowDragOver)
    window.addEventListener('drop', onWindowDrop)
})

onBeforeUnmount(() => {
    searchGeneration++
    clearTimeout(searchTimer)
    searchTimer = null
    window.removeEventListener('keydown', handleKeydown)
    window.removeEventListener('dragenter', onWindowDragEnter)
    window.removeEventListener('dragleave', onWindowDragLeave)
    window.removeEventListener('dragover', onWindowDragOver)
    window.removeEventListener('drop', onWindowDrop)
})

watch(searchQuery, scheduleChatSearch)

watch(
    () => chatStore.currentChat?.id,
    (chatId) => {
        pendingInitialScrollChatId.value = chatId || null
        pendingInitialScrollSawLoading.value = false
        searchQuery.value = ''
        mediaSearchResults.value = []
        activeSearchMessageId.value = null
        searchGeneration += 1
        clearTimeout(searchTimer)
        isSearchLoading.value = false
        isSearchIndexing.value = false
    },
    { flush: 'post' }
)

watch(
    () => [chatStore.currentChat?.id, chatStore.isLoadingMessages, chatStore.messages.length],
    async ([chatId, isLoading]) => {
        if (!chatId || pendingInitialScrollChatId.value !== chatId) return

        if (isLoading) {
            pendingInitialScrollSawLoading.value = true
            return
        }

        if (!pendingInitialScrollSawLoading.value) return

        pendingInitialScrollChatId.value = null
        pendingInitialScrollSawLoading.value = false
        await nextTick()
        messageListRef.value?.scrollToBottom(1800)
    },
    { flush: 'post' }
)

watch(
    () => chatStore.messages.at(-1)?.id,
    async (newLastId, oldLastId) => {
        if (!newLastId || !oldLastId || String(newLastId) === String(oldLastId)) return
        if (chatStore.isLoadingMessages || isSearchIndexing.value || Number(newLastId) < Number(oldLastId)) return

        const lastMessage = chatStore.messages.at(-1)
        const isNearBottom = messageListRef.value?.isChatNearBottom(320)
        const shouldStickToBottom =
            messageListRef.value?.keepScrollPinnedToBottom ||
            isNearBottom ||
            lastMessage?.direction === 'to'
        if (!shouldStickToBottom) return

        await nextTick()
        messageListRef.value?.scrollToBottom(1600)
    },
    { flush: 'pre' }
)

watch(
    () => {
        const lastMessage = chatStore.messages.at(-1)
        if (!lastMessage) return ''
        const attachmentsState = Array.isArray(lastMessage.attachments)
            ? lastMessage.attachments
                  .map(
                      (item) =>
                          `${item.id || item.media_id || ''}:${item.status || ''}:${item.progress ?? ''}:${item.url || ''}`
                  )
                  .join('|')
            : ''
        return [lastMessage.id, lastMessage._pending, lastMessage._failed, attachmentsState]
    },
    async (current, previous) => {
        if (!current || !previous || current[0] !== previous[0] || chatStore.isLoadingMessages || isSearchIndexing.value) return
        const isNearBottom = messageListRef.value?.isChatNearBottom(360)
        if (!messageListRef.value?.keepScrollPinnedToBottom && !isNearBottom) return
        await nextTick()
        messageListRef.value?.scrollToBottom(900)
    },
    { flush: 'post' }
)

const toggleSearch = () => {
    isSearchVisible.value = !isSearchVisible.value
    if (isSearchVisible.value) {
        nextTick(() => {
            const input = document.getElementById('chat-message-search')
            input?.focus()
        })
    } else {
        searchQuery.value = ''
        mediaSearchResults.value = []
        activeSearchMessageId.value = null
        searchGeneration += 1
        clearTimeout(searchTimer)
        isSearchLoading.value = false
        isSearchIndexing.value = false
    }
}

onMounted(async () => {
    await nextTick()
    const stop = watch(
        () => chatStore.isLoadingMessages,
        async (isLoading) => {
            if (!isLoading) {
                await nextTick()
                messageListRef.value?.scrollToBottom()
                stop()
            }
        }
    )
})
</script>

<template>
    <section class="chat__window f fdc">
        <transition name="k-fade">
            <div v-if="isDragOver" class="chat__drop__overlay f fdc faic fjcc">
                <div class="chat__drop__inner f fdc faic fjcc g12">
                    <AppIcon name="download" size="48" />
                    <p>Отпустите файлы для отправки</p>
                </div>
            </div>
        </transition>
        <div class="chat__conversation f fdc h-100 g4" v-if="chatStore.currentChat">
            <ChatHeader
                :is-mobile-true="isMobileTrue"
                v-model:is-search-visible="isSearchVisible"
                v-model:search-query="searchQuery"
                :search-status-text="searchStatusText"
                :search-results-count="searchResultsCount"
                @toggle-search="toggleSearch"
                @go-to-search-result="goToSearchResult"
                @come-back="comeBack"
            />
            <MessageList
                ref="messageListRef"
                :search-result-ids="searchResultIds"
                :active-search-result-id="activeSearchResult?.message_id"
                :bottom-inset="composerHeight"
                @reply-to-message="replyToMessage"
            />
            <div
                v-if="canSendMessages"
                ref="composerRef"
                class="chat__composer"
            >
                <MessageInput
                    :reply-to="chatStore.replyToMessage"
                    ref="messageInputRef"
                    @send="sendToMessage"
                    @layout-change="measureComposer"
                />
            </div>
            <AppEmptyState
                v-else
                title="Личные сообщения отключены"
                description="Собеседник запретил отправку личных сообщений."
            />
        </div>
        <div v-else class="f fdc faic fjcc h-100 u__s g12">
            <p v-if="chatStore.chats.length > 0">Выберите чат для начала общения</p>
            <AppButton variant="secondary" @click="openCreateChat">Создать чат</AppButton>
        </div>
    </section>
</template>
