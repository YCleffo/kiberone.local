<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick, watch, onUnmounted } from 'vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useChatGlobalAudioStore } from '@/features/chat/stores/chatGlobalAudioStore.js'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useMessageActions } from '../composables/useMessageActions.js'
import ForwardModal from './ForwardModal.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import MessageItem from './MessageItem.vue'
import { getMessageFileItems } from '@/shared/media/useFileItems.js'
import { downloadFileItem } from '@/shared/media/filePreviewHelpers.js'
import { copyToClipboard } from '@/shared/lib/clipboard.js'

defineProps({
    searchResultIds: {
        type: Object, // Set
        default: () => new Set()
    },
    activeSearchResultId: {
        type: Number,
        default: null
    }
})

const emit = defineEmits(['reply-to-message'])

const chatStore = useChatStore()
const playerStore = useChatGlobalAudioStore()
const menuStore = useContextMenuStore()
const modalStore = useModalStore()
const { deleteMessageWithConfirm } = useMessageActions()

const showScrollToBottomBtn = ref(false)
const isScrollingUp = ref(false)
const currentFloatingDate = ref('')
let scrollUpTimer = null
let lastScrollTop = 0

const chatBodyRef = ref(null)

const isMouseDown = ref(false)
let startSelectionId = null
let lastHoveredMessageId = null
let longPressTimer = null
let touchSelectionActive = false
let startTouchSelectionId = null
let lastTouchedMessageId = null
let autoScrollDirection = null
let autoScrollInterval = null
let autoScrollFrameId = null
let lastTouchX = 0
let lastTouchY = 0
let lastMouseX = 0
let lastMouseY = 0
let selectionUpdateInterval = null

const pendingReadIds = new Set()
const readingIds = new Set()
let readTimeout = null

const SELECTION_UPDATE_INTERVAL_MS = 100
const SCROLL_INTERVAL_MS = 60
const MAX_SCROLL_SPEED = 4
const EDGE_THRESHOLD = 40

const keepScrollPinnedToBottom = ref(true)
const isAutoScrollingToBottom = ref(false)
let scrollToBottomRaf = null
let scrollToBottomStopAt = 0
let scrollToBottomTimers = []
let scrollRaf = null
let observer = null

const getMessageAttachments = getMessageFileItems

function downloadAttachment(attachment) {
    downloadFileItem(attachment)
}

function getMessageFromEvent(event) {
    const messageId = event.target.closest('[data-message-id]')?.dataset?.messageId
    return chatStore.messages.find((m) => m.id === Number(messageId)) || null
}

function getAttachmentFromEvent(event, message) {
    const attachmentEl = event.target.closest('[data-attachment-index]')
    if (!attachmentEl || !message) return null
    const index = Number(attachmentEl.dataset.attachmentIndex)
    if (!Number.isFinite(index)) return null
    return getMessageAttachments(message)[index] || null
}

const handleWrapperContextMenu = (event) => {
    event.preventDefault()

    const message = getMessageFromEvent(event)
    if (!message) return

    const attachment = getAttachmentFromEvent(event, message)
    const items = []

    if (attachment) {
        items.push({
            label: 'Скачать',
            action: () => downloadAttachment(attachment)
        })
    }

    items.push(
        {
            label: 'Ответить',
            action: () => emit('reply-to-message', message)
        },
        {
            label: 'Переслать',
            action: () => {
                chatStore.setForwardMessage(message)
                modalStore.openModal('Переслать', ForwardModal)
            }
        },
        {
            label: 'Скопировать',
            action: () => {
                const username = message.user?.name || 'Неизвестный участник'
                const date = new Date(message.created_at)
                const formattedDate = date.toLocaleString('ru-RU', {
                    day: '2-digit',
                    month: '2-digit',
                    year: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                })
                const textToCopy = `${username} [${formattedDate}]:\n${message.text}`
                void copyToClipboard(textToCopy)
            }
        },
        {
            label: 'Редактировать',
            action: () => {
                chatStore.setEditingMessage(message)
                nextTick(() => {
                    const editor = document.querySelector('[contenteditable]')
                    if (editor) {
                        editor.innerText = message.text
                        editor.focus()
                    }
                })
            }
        },
        {
            label: 'Удалить',
            action: () => deleteMessageWithConfirm(message)
        }
    )

    menuStore.showMenu(event, items, message)
}

function formatDay(dateStr) {
    if (!dateStr) return ''

    const date = new Date(String(dateStr).replace(' ', 'T'))
    if (isNaN(date.getTime())) return ''

    const today = new Date()
    const yesterday = new Date()
    yesterday.setDate(today.getDate() - 1)

    const isToday = date.toDateString() === today.toDateString()
    const isYesterday = date.toDateString() === yesterday.toDateString()

    if (isToday) return 'сегодня'
    if (isYesterday) return 'вчера'

    const options = {
        day: '2-digit',
        month: 'long'
    }

    if (date.getFullYear() !== today.getFullYear()) {
        options.year = 'numeric'
    }

    return date.toLocaleDateString('ru-RU', options)
}

const messagesByDay = computed(() => {
    const map = new Map()

    chatStore.messages.forEach((msg) => {
        const rawDate = msg.date || msg.created_at
        if (!rawDate) return
        const dateObj = new Date(String(rawDate).replace(' ', 'T'))
        if (isNaN(dateObj.getTime())) return

        const dayStr = dateObj.toDateString()
        if (!map.has(dayStr)) {
            map.set(dayStr, {
                formatted: formatDay(rawDate),
                messages: []
            })
        }
        map.get(dayStr).messages.push(msg)
    })

    return Array.from(map.values())
})

function handleTouchStart(messageId) {
    longPressTimer = setTimeout(() => {
        const msg = chatStore.messages.find((m) => m.id === messageId)

        if (msg?.isSelected) {
            chatStore.toggleSelection(messageId)
            touchSelectionActive = false
        } else {
            touchSelectionActive = true
            startTouchSelectionId = lastTouchedMessageId = messageId
            window.vibrate?.('selection')
            selectionUpdateInterval = setInterval(
                updateTouchSelection,
                SELECTION_UPDATE_INTERVAL_MS
            )
        }
    }, 400)
}

function handleTouchMove(event) {
    if (!touchSelectionActive) return

    const { clientX, clientY } = event.touches[0]
    lastTouchX = clientX
    lastTouchY = clientY

    const { top, bottom } = chatBodyRef.value.getBoundingClientRect()
    const above = clientY < top + EDGE_THRESHOLD
    const below = clientY > bottom - EDGE_THRESHOLD

    autoScrollDirection = above
        ? -getScrollSpeed(clientY - top)
        : below
          ? getScrollSpeed(bottom - clientY)
          : null

    if (autoScrollDirection !== null && autoScrollInterval === null) {
        autoScrollFrameId = requestAnimationFrame(doAutoScroll)
    } else if (autoScrollDirection === null && autoScrollInterval !== null) {
        cancelAnimationFrame(autoScrollFrameId)
        autoScrollFrameId = null
    }

    updateTouchSelection()
}

function handleTouchEnd() {
    clearTimeout(longPressTimer)
    longPressTimer = null

    clearInterval(selectionUpdateInterval)
    selectionUpdateInterval = null

    touchSelectionActive = false
    startTouchSelectionId = null
    lastTouchedMessageId = null

    clearInterval(autoScrollInterval)
    autoScrollInterval = null
    autoScrollDirection = null

    if (chatStore.getSelectedMessages.length < 2) {
        chatStore.resetSelection()
    }
}

function handleMouseDown(e, messageId) {
    if (e.button !== 0) return
    if (window.getSelection()?.toString()) return
    if (e.target.closest('.message__item')) return

    e.preventDefault()
    const msg = chatStore.messages.find((m) => m.id === messageId)

    if (msg?.isSelected) {
        chatStore.toggleSelection(messageId)
        isMouseDown.value = false
    } else {
        isMouseDown.value = true
        startSelectionId = messageId
        lastHoveredMessageId = messageId
        lastMouseX = e.clientX
        lastMouseY = e.clientY
    }
}

function handleMouseMove(e) {
    if (!isMouseDown.value || startSelectionId === null) return

    const { clientX, clientY } = e
    lastMouseX = clientX
    lastMouseY = clientY
    const { top, bottom } = chatBodyRef.value.getBoundingClientRect()
    const target = document.elementFromPoint(clientX, clientY)
    const messageEl = target?.closest('[data-message-id]')
    const messageId = messageEl ? Number(messageEl.dataset.messageId) : null

    if (!isNaN(messageId) && messageId !== lastHoveredMessageId) {
        lastHoveredMessageId = messageId
        chatStore.setDynamicRangeSelection(startSelectionId, messageId)
    }

    const above = clientY < top + EDGE_THRESHOLD
    const below = clientY > bottom - EDGE_THRESHOLD

    autoScrollDirection = above
        ? -getScrollSpeed(clientY - top)
        : below
          ? getScrollSpeed(bottom - clientY)
          : null

    if (autoScrollDirection !== null && autoScrollInterval === null) {
        autoScrollInterval = setInterval(() => {
            doAutoScroll()
            updateMouseSelection(clientX, clientY)
        }, SCROLL_INTERVAL_MS)
    } else if (autoScrollDirection === null && autoScrollInterval !== null) {
        clearInterval(autoScrollInterval)
        autoScrollInterval = null
    }
}

function handleMouseLeave(e) {
    if (!isMouseDown.value || !chatBodyRef.value) return

    const { top, bottom } = chatBodyRef.value.getBoundingClientRect()
    const y = e.clientY

    const above = y < top + EDGE_THRESHOLD
    const below = y > bottom - EDGE_THRESHOLD

    autoScrollDirection = above
        ? -getScrollSpeed(y - top)
        : below
          ? getScrollSpeed(bottom - y)
          : null

    if (autoScrollDirection !== null && autoScrollFrameId === null) {
        autoScrollFrameId = requestAnimationFrame(doAutoScroll)
    }
}

function handleMouseUp() {
    isMouseDown.value = false
    startSelectionId = null
    lastHoveredMessageId = null

    clearInterval(autoScrollInterval)
    autoScrollInterval = null

    if (chatStore.getSelectedMessages.length < 2) {
        chatStore.resetSelection()
    }
}

function getScrollSpeed(distanceToEdge) {
    const ratio = 1 - Math.min(Math.abs(distanceToEdge) / EDGE_THRESHOLD, 1)
    return Math.ceil(ratio * MAX_SCROLL_SPEED)
}

function doAutoScroll() {
    const container = chatBodyRef.value

    if (
        !container ||
        autoScrollDirection === null ||
        (!touchSelectionActive && !isMouseDown.value)
    ) {
        cancelAnimationFrame(autoScrollFrameId)
        autoScrollFrameId = null
        return
    }

    container.scrollTop += autoScrollDirection

    if (touchSelectionActive) {
        updateTouchSelection()
    } else if (isMouseDown.value) {
        updateMouseSelection(lastMouseX, lastMouseY)
    }

    autoScrollFrameId = requestAnimationFrame(doAutoScroll)
}

function updateTouchSelection() {
    const el = document.elementFromPoint(lastTouchX, lastTouchY)
    const messageEl = el?.closest('[data-message-id]')

    if (messageEl) {
        const messageId = Number(messageEl.dataset.messageId)
        if (!isNaN(messageId) && messageId !== lastTouchedMessageId) {
            lastTouchedMessageId = messageId
            chatStore.setDynamicRangeSelection(startTouchSelectionId, messageId)
        }
    }
}

function updateMouseSelection(x, y) {
    const el = document.elementFromPoint(x, y)
    const messageEl = el?.closest('[data-message-id]')
    if (messageEl) {
        const messageId = Number(messageEl.dataset.messageId)
        if (!isNaN(messageId) && messageId !== lastHoveredMessageId) {
            lastHoveredMessageId = messageId
            chatStore.setDynamicRangeSelection(startSelectionId, messageId)
        }
    }
}

function handleScrollDirection() {
    const el = chatBodyRef.value
    if (!el) return
    const st = el.scrollTop
    if (st < 40) {
        isScrollingUp.value = false
        clearTimeout(scrollUpTimer)
    } else if (st < lastScrollTop - 2) {
        isScrollingUp.value = true
        clearTimeout(scrollUpTimer)
        scrollUpTimer = window.setTimeout(() => {
            isScrollingUp.value = false
        }, 1500)
        findCurrentFloatingDate()
    } else if (st > lastScrollTop + 2) {
        isScrollingUp.value = false
        clearTimeout(scrollUpTimer)
    }
    lastScrollTop = Math.max(0, st)
}

function findCurrentFloatingDate() {
    const container = chatBodyRef.value
    if (!container) return

    const groups = container.querySelectorAll('.day-group')
    if (groups.length === 0) return

    const containerTop = container.getBoundingClientRect().top
    let activeDate = ''

    for (let i = 0; i < groups.length; i++) {
        const rect = groups[i].getBoundingClientRect()
        if (rect.top <= containerTop + 100 && rect.bottom > containerTop) {
            const separator = groups[i].querySelector('.day-separator p')
            if (separator) activeDate = separator.innerText
            break
        }
    }

    if (!activeDate) {
        for (let i = 0; i < groups.length; i++) {
            if (groups[i].getBoundingClientRect().bottom > containerTop) {
                const separator = groups[i].querySelector('.day-separator p')
                if (separator) activeDate = separator.innerText
                break
            }
        }
    }

    if (activeDate && activeDate !== currentFloatingDate.value) {
        currentFloatingDate.value = activeDate
    }
}

function getChatBottomGap() {
    const el = chatBodyRef.value
    if (!el) return 0
    return Math.max(0, el.scrollHeight - el.clientHeight - el.scrollTop)
}

function isChatNearBottom(threshold = 220) {
    const el = chatBodyRef.value
    if (!el) return true
    return getChatBottomGap() <= threshold
}

function setChatScrollToBottom() {
    const el = chatBodyRef.value
    if (!el) return
    el.scrollTop = el.scrollHeight
    showScrollToBottomBtn.value = false
}

function stopScrollToBottomLoop() {
    if (scrollToBottomRaf) {
        cancelAnimationFrame(scrollToBottomRaf)
        scrollToBottomRaf = null
    }

    scrollToBottomTimers.forEach((timer) => clearTimeout(timer))
    scrollToBottomTimers = []
    scrollToBottomStopAt = 0
    isAutoScrollingToBottom.value = false
}

function startScrollToBottomLoop(duration = 1200) {
    if (!chatBodyRef.value) return

    keepScrollPinnedToBottom.value = true
    isAutoScrollingToBottom.value = true
    scrollToBottomStopAt = Math.max(scrollToBottomStopAt, performance.now() + duration)

    const run = () => {
        setChatScrollToBottom()

        if (performance.now() < scrollToBottomStopAt) {
            scrollToBottomRaf = requestAnimationFrame(run)
            return
        }

        scrollToBottomRaf = null
        isAutoScrollingToBottom.value = false
        keepScrollPinnedToBottom.value = isChatNearBottom()
    }

    if (!scrollToBottomRaf) {
        scrollToBottomRaf = requestAnimationFrame(run)
    }

    scrollToBottomTimers.forEach((timer) => clearTimeout(timer))
    scrollToBottomTimers = [80, 180, 360, 720, 1200, 1800].map((delay) =>
        window.setTimeout(() => {
            if (keepScrollPinnedToBottom.value || isAutoScrollingToBottom.value) {
                setChatScrollToBottom()
            }
        }, delay)
    )
}

// Гвард позиции при смене высоты плеера: когда глобальный аудиоплеер
// появляется или исчезает в шапке чата, высота шапки меняется и весь список
// сообщений съезжает вниз/вверх ровно на высоту плеера. Чтобы сообщения
// оставались на месте, компенсируем scrollTop на дельту смещения списка.
// OffsetTop меняется только когда меняется что-то НАД списком (шапка),
// поэтому рост поля ввода не даёт ложных срабатываний.
const PLAYER_LAYOUT_GUARD_MS = 800
let playerLayoutGuardRaf = null
let playerLayoutGuardPrevOffsetTop = 0
let playerLayoutGuardStopAt = 0

function stopPlayerLayoutGuard() {
    if (playerLayoutGuardRaf) {
        cancelAnimationFrame(playerLayoutGuardRaf)
        playerLayoutGuardRaf = null
    }
}

function startPlayerLayoutGuard(prevOffsetTop) {
    const el = chatBodyRef.value
    if (!el) return

    stopPlayerLayoutGuard()
    playerLayoutGuardPrevOffsetTop = prevOffsetTop ?? el.offsetTop
    playerLayoutGuardStopAt = performance.now() + PLAYER_LAYOUT_GUARD_MS

    const run = () => {
        const body = chatBodyRef.value
        if (!body) {
            stopPlayerLayoutGuard()
            return
        }

        const offsetTop = body.offsetTop
        if (offsetTop !== playerLayoutGuardPrevOffsetTop) {
            const delta = offsetTop - playerLayoutGuardPrevOffsetTop
            playerLayoutGuardPrevOffsetTop = offsetTop
            body.scrollTop += delta
        }

        if (performance.now() < playerLayoutGuardStopAt) {
            playerLayoutGuardRaf = requestAnimationFrame(run)
        } else {
            stopPlayerLayoutGuard()
        }
    }

    playerLayoutGuardRaf = requestAnimationFrame(run)
}

watch(
    () => playerStore.isVisible,
    () => {
        if (!chatStore.currentChat?.id) return
        const el = chatBodyRef.value
        if (!el) return
        // flush: 'sync' — обработчик срабатывает до вставки плеера в DOM,
        // поэтому фиксируем положение списка до изменения раскладки шапки.
        startPlayerLayoutGuard(el.offsetTop)
    },
    { flush: 'sync' }
)

const handleChatScroll = () => {
    handleScrollDirection()

    if (scrollRaf) return
    scrollRaf = requestAnimationFrame(async () => {
        scrollRaf = null
        const el = chatBodyRef.value
        if (!el || chatStore.isLoadingMessages) return

        const topGap = el.scrollTop
        const bottomGap = getChatBottomGap()
        const canScroll = el.scrollHeight > el.clientHeight + 20
        showScrollToBottomBtn.value = bottomGap > 200

        if (!isAutoScrollingToBottom.value) {
            keepScrollPinnedToBottom.value = bottomGap <= 220
        }

        const nearTop = canScroll && topGap < 150
        const nearBottom = canScroll && bottomGap < 150

        if (nearTop && !isAutoScrollingToBottom.value) await loadOlderWithStick()
        if (nearBottom) await chatStore.loadMessages({ direction: 'newer' })
    })
}

const loadOlderWithStick = async () => {
    const el = chatBodyRef.value
    if (!el) return
    const prevHeight = el.scrollHeight
    const prevTop = el.scrollTop
    const added = await chatStore.loadMessages({ direction: 'older' })
    if (!added) return
    await nextTick()
    el.scrollTop = el.scrollHeight - prevHeight + prevTop
}

const observeMessageVisibility = () => {
    observer?.disconnect()
    const chatBody = chatBodyRef.value
    const chatId = chatStore.currentChat?.id
    if (!chatBody || !chatId || document.hidden || typeof IntersectionObserver === 'undefined')
        return

    observer = new IntersectionObserver(
        (entries) => {
            if (chatStore.currentChat?.id !== chatId || document.hidden) return
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    const messageId = parseInt(entry.target.dataset.messageId)
                    const message = chatStore.messages.find((msg) => msg.id === messageId)

                    if (
                        message?.direction === 'from' &&
                        !(message.read_by_me ?? message.read) &&
                        !readingIds.has(messageId)
                    ) {
                        pendingReadIds.add(messageId)
                        scheduleMarkAsRead()
                    }
                }
            })
        },
        {
            root: chatBody,
            rootMargin: '0px',
            threshold: 0.1
        }
    )

    chatBody.querySelectorAll('[data-message-id]').forEach((message) => observer.observe(message))
}

const scheduleMarkAsRead = () => {
    if (readTimeout) return

    const chatId = chatStore.currentChat?.id
    readTimeout = setTimeout(async () => {
        readTimeout = null
        const ids = Array.from(pendingReadIds)
        pendingReadIds.clear()
        if (!ids.length || chatStore.currentChat?.id !== chatId || document.hidden) return

        ids.forEach((id) => readingIds.add(id))
        try {
            await chatStore.markMessagesAsRead(chatId, ids)
        } finally {
            ids.forEach((id) => readingIds.delete(id))
        }
    }, 500)
}

const clearPendingReads = () => {
    clearTimeout(readTimeout)
    readTimeout = null
    pendingReadIds.clear()
}

const scrollToBottom = (duration = 1200) => {
    nextTick(() => {
        startScrollToBottomLoop(duration)
    })
}

async function scrollToMessage(messageId, { loadIfMissing = false } = {}) {
    if (!messageId) return

    await nextTick()
    let target = Array.from(document.querySelectorAll('[data-message-id]')).find(
        (el) => String(el.dataset.messageId) === String(messageId)
    )

    if (!target && loadIfMissing) {
        await chatStore.loadMessageContext(messageId)
        await nextTick()
        target = Array.from(document.querySelectorAll('[data-message-id]')).find(
            (el) => String(el.dataset.messageId) === String(messageId)
        )
    }

    if (!target) return

    target.scrollIntoView({ behavior: 'smooth', block: 'center' })
    target.classList.add('message__item__content--highlight')
    window.setTimeout(() => {
        target.classList.remove('message__item__content--highlight')
    }, 1400)
}

onMounted(() => {
    observeMessageVisibility()
    document.addEventListener('visibilitychange', observeMessageVisibility)
    window.addEventListener('online', observeMessageVisibility)
    window.addEventListener('mouseup', handleMouseUp)
    window.addEventListener('mousemove', handleMouseMove)
})

onUnmounted(() => {
    if (observer) {
        observer.disconnect()
    }
    stopPlayerLayoutGuard()
})

onBeforeUnmount(() => {
    clearPendingReads()
    document.removeEventListener('visibilitychange', observeMessageVisibility)
    window.removeEventListener('online', observeMessageVisibility)
    clearTimeout(scrollUpTimer)
    scrollUpTimer = null
    clearInterval(selectionUpdateInterval)
    selectionUpdateInterval = null
    clearInterval(autoScrollInterval)
    autoScrollInterval = null
    if (autoScrollFrameId) {
        cancelAnimationFrame(autoScrollFrameId)
        autoScrollFrameId = null
    }
    if (scrollRaf) {
        cancelAnimationFrame(scrollRaf)
        scrollRaf = null
    }
    stopScrollToBottomLoop()
    window.removeEventListener('mouseup', handleMouseUp)
    window.removeEventListener('mousemove', handleMouseMove)
})

watch(() => chatStore.currentChat?.id, clearPendingReads, { flush: 'sync' })
watch(() => chatStore.messages.map((message) => message.id), observeMessageVisibility, {
    flush: 'post'
})

// Expose public methods to the parent
defineExpose({
    scrollToBottom,
    scrollToMessage,
    keepScrollPinnedToBottom,
    isChatNearBottom
})
</script>

<template>
    <div
        ref="chatBodyRef"
        class="chat__body message__date__group f fdc fjcs g6 relative scrollbar"
        @scroll.passive="handleChatScroll"
        @mouseup="handleMouseUp"
        @mouseleave="handleMouseLeave"
        @contextmenu="handleWrapperContextMenu($event)"
        @touchmove.passive="handleTouchMove"
        @touchend="handleTouchEnd"
        @touchcancel="handleTouchEnd"
    >
        <transition name="k-fade">
            <div
                class="message__to__bottom pointer f faic fjcc"
                @click="scrollToBottom"
                v-if="showScrollToBottomBtn"
            >
                <AppIcon name="arrow-down" />
            </div>
        </transition>
        <transition name="k-fade">
            <div v-if="chatStore.isLoadingMessages" class="f fjcc faic u__s load__message u__s">
                <p>Загрузка сообщений...</p>
            </div>
        </transition>
        <AppEmptyState
            v-if="chatStore.messages.length === 0"
            title="Сообщений пока нет"
            class="h-100 u__s chat-messages-empty"
        />
        <div v-else>
            <div class="day-separator-sticky-wrapper">
                <div
                    class="day-separator-sticky f fjcc u__s"
                    :class="{
                        'day-separator-sticky--visible': isScrollingUp && currentFloatingDate
                    }"
                >
                    <p v-if="currentFloatingDate">{{ currentFloatingDate }}</p>
                </div>
            </div>
            <div
                v-for="dayGroup in messagesByDay"
                :key="dayGroup.formatted"
                class="day-group f fdc g6"
            >
                <div class="day-separator f fjcc u__s">
                    <p>{{ dayGroup.formatted }}</p>
                </div>
                <MessageItem
                    v-for="message in dayGroup.messages"
                    :key="message.id"
                    :message="message"
                    :is-search-result-message="searchResultIds.has(message.id)"
                    :is-active-search-message="activeSearchResultId === message.id"
                    @mousedown="handleMouseDown($event, message.id)"
                    @touchstart="handleTouchStart(message.id)"
                    @media-loaded="scrollToBottom(900)"
                    @reply-to-message="emit('reply-to-message', $event)"
                    @scroll-to-message="scrollToMessage($event)"
                />
            </div>
        </div>
    </div>
</template>
