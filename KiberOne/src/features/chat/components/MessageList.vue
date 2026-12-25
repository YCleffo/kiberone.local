<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick, watch, onUnmounted } from 'vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { createMessageVisibility } from '@/features/chat/lib/messageVisibility.js'
import { useMessageActions } from '../composables/useMessageActions.js'
import ForwardModal from './ForwardModal.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import MessageRows from './MessageRows.vue'
import { buildMessageRows, messageRowKey } from '../lib/virtualMessageLayout.js'
import { useVirtualMessageWindow } from '../composables/useVirtualMessageWindow.js'
import { getMessageFileItems } from '@/shared/media/useFileItems.js'
import { downloadFileItem } from '@/shared/media/filePreviewHelpers.js'
import { copyToClipboard } from '@/shared/lib/clipboard.js'

defineProps({
    bottomInset: { type: Number, default: 0 },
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
const menuStore = useContextMenuStore()
const modalStore = useModalStore()
const { deleteMessageWithConfirm } = useMessageActions()

const showScrollToBottomBtn = ref(false)
const isScrollingUp = ref(false)
let scrollUpTimer = null
let lastScrollTop = 0

const chatBodyRef = ref(null)
const virtualContentRef = ref(null)

const isMouseDown = ref(false)
let startSelectionId = null
let lastHoveredMessageId = null
let rangeGesture = null
let mouseDragged = false
let longPressTimer = null
let longPressHandled = false
let touchSelectionActive = false
let startTouchSelectionId = null
let lastTouchedMessageId = null
let autoScrollDirection = null
let autoScrollFrameId = null
let touchStartX = 0
let touchStartY = 0
let lastTouchX = 0
let lastTouchY = 0
let lastMouseX = 0
let lastMouseY = 0
let suppressSelectionClickUntil = 0

const pendingReadIds = new Set()
const readingIds = new Set()
let readTimeout = null
let readRetryTimeout = null
let readRetries = 0

const MAX_SCROLL_SPEED = 4
const EDGE_THRESHOLD = 40

const keepScrollPinnedToBottom = ref(true)
const messageRows = computed(() => buildMessageRows(chatStore.messages))
const chatId = computed(() => chatStore.currentChat?.id)
const virtualWindow = useVirtualMessageWindow({
    rows: messageRows,
    rootRef: chatBodyRef,
    contentRef: virtualContentRef,
    chatId,
    shouldPin: () => keepScrollPinnedToBottom.value
})
const { range, visibleRows, visibleDate: currentFloatingDate, measureDirective } = virtualWindow
const highlightedMessageId = ref(null)
let highlightTimer = null
let jumpGeneration = 0
let scrollRaf = null
let userScrolled = false

const getMessageAttachments = getMessageFileItems

function downloadAttachment(attachment) {
    downloadFileItem(attachment)
}

function getMessageFromEvent(event) {
    const messageId = event.target.closest('[data-message-id]')?.dataset?.messageId
    return chatStore.messages.find((m) => Number(m.id) === Number(messageId)) || null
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
            label: message.isSelected ? 'Снять выделение' : 'Выбрать',
            action: () => chatStore.toggleSelection(message.id)
        },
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

function suppressSelectionContextMenu(event) {
    if (!touchSelectionActive && !longPressHandled && !mouseDragged) return
    event.preventDefault()
    event.stopPropagation()
}

function selectionTarget(event) {
    const message = getMessageFromEvent(event)
    return message && !message._pending && !message._failed ? message : null
}

function createRangeGesture(message) {
    return {
        baseline: new Map(chatStore.getSelectedMessages.map((item) => [Number(item.id), item])),
        select: !message.isSelected
    }
}

function handleTouchStart(event) {
    clearTimeout(longPressTimer)
    longPressHandled = false
    suppressSelectionClickUntil = 0
    const message = selectionTarget(event)
    if (!message || event.touches.length !== 1) return
    if (!chatStore.getSelectedMessages.length && event.target.closest('button, input, a, [role="slider"]')) return

    const touch = event.touches[0]
    touchStartX = lastTouchX = touch.clientX
    touchStartY = lastTouchY = touch.clientY
    longPressTimer = setTimeout(() => {
        longPressHandled = true
        rangeGesture = createRangeGesture(message)
        touchSelectionActive = true
        startTouchSelectionId = lastTouchedMessageId = Number(message.id)
        window.getSelection()?.removeAllRanges()
        chatStore.setDynamicRangeSelection(message.id, message.id, rangeGesture)
        window.vibrate?.('selection')
    }, 400)
}

function handleTouchMove(event) {
    const touch = event.touches[0]
    if (!touch) return
    lastTouchX = touch.clientX
    lastTouchY = touch.clientY

    if (!touchSelectionActive) {
        if (Math.hypot(lastTouchX - touchStartX, lastTouchY - touchStartY) > 8) {
            clearTimeout(longPressTimer)
            longPressTimer = null
        }
        return
    }

    if (event.cancelable) event.preventDefault()
    updateTouchSelection()
    updateAutoScroll(lastTouchY)
}

function handleTouchEnd() {
    clearTimeout(longPressTimer)
    longPressTimer = null
    if (longPressHandled) suppressSelectionClickUntil = Date.now() + 400
    longPressHandled = false
    touchSelectionActive = false
    startTouchSelectionId = null
    lastTouchedMessageId = null
    rangeGesture = null
    stopAutoScroll()
}

function handleMouseDown(event) {
    if (event.button !== 0 || event.sourceCapabilities?.firesTouchEvents) return
    suppressSelectionClickUntil = 0
    const message = selectionTarget(event)
    if (!message) return
    const selectionActive = chatStore.getSelectedMessages.length > 0
    if (!selectionActive && (event.target.closest('.message__item') || window.getSelection()?.toString())) return

    if (selectionActive) window.getSelection()?.removeAllRanges()
    if (!event.target.closest('.message-selection-check')) event.preventDefault()
    rangeGesture = createRangeGesture(message)
    isMouseDown.value = true
    mouseDragged = false
    startSelectionId = lastHoveredMessageId = Number(message.id)
    lastMouseX = event.clientX
    lastMouseY = event.clientY
}

function handleMouseMove(event) {
    if (!isMouseDown.value || startSelectionId === null) return
    lastMouseX = event.clientX
    lastMouseY = event.clientY
    updateMouseSelection(lastMouseX, lastMouseY)
    updateAutoScroll(lastMouseY)
}

function handleMouseUp() {
    if (isMouseDown.value && mouseDragged) suppressSelectionClickUntil = Date.now() + 400
    isMouseDown.value = false
    mouseDragged = false
    startSelectionId = null
    lastHoveredMessageId = null
    rangeGesture = null
    stopAutoScroll()
}

function suppressSelectionClick(event) {
    if (Date.now() >= suppressSelectionClickUntil) return
    suppressSelectionClickUntil = 0
    event.preventDefault()
    event.stopPropagation()
}

function getScrollSpeed(distanceToEdge) {
    const ratio = 1 - Math.min(Math.abs(distanceToEdge) / EDGE_THRESHOLD, 1)
    return Math.max(1, Math.ceil(ratio * MAX_SCROLL_SPEED))
}

function stopAutoScroll() {
    autoScrollDirection = null
    if (autoScrollFrameId !== null) cancelAnimationFrame(autoScrollFrameId)
    autoScrollFrameId = null
}

function updateAutoScroll(y) {
    const root = chatBodyRef.value
    if (!root) return
    const { top, bottom } = root.getBoundingClientRect()
    autoScrollDirection = y < top + EDGE_THRESHOLD
        ? -getScrollSpeed(Math.max(0, y - top))
        : y > bottom - EDGE_THRESHOLD
            ? getScrollSpeed(Math.max(0, bottom - y))
            : null

    if (autoScrollDirection === null) stopAutoScroll()
    else if (autoScrollFrameId === null) autoScrollFrameId = requestAnimationFrame(doAutoScroll)
}

function doAutoScroll() {
    autoScrollFrameId = null
    const root = chatBodyRef.value
    if (!root || autoScrollDirection === null || (!touchSelectionActive && !isMouseDown.value)) return
    root.scrollTop += autoScrollDirection
    if (touchSelectionActive) updateTouchSelection()
    else updateMouseSelection(lastMouseX, lastMouseY)
    autoScrollFrameId = requestAnimationFrame(doAutoScroll)
}

function messageIdAtPoint(x, y) {
    const root = chatBodyRef.value
    if (!root) return null
    const rect = root.getBoundingClientRect()
    const target = document.elementFromPoint(
        Math.min(Math.max(x, rect.left + 1), rect.right - 1),
        Math.min(Math.max(y, rect.top + 1), rect.bottom - 1)
    )
    const element = target?.closest('[data-message-id]')
    if (!element || !root.contains(element)) return null
    const id = Number(element.dataset.messageId)
    return Number.isFinite(id) ? id : null
}

function updateTouchSelection() {
    const messageId = messageIdAtPoint(lastTouchX, lastTouchY)
    if (messageId === null || messageId === lastTouchedMessageId) return
    lastTouchedMessageId = messageId
    chatStore.setDynamicRangeSelection(startTouchSelectionId, messageId, rangeGesture)
}

function updateMouseSelection(x, y) {
    const messageId = messageIdAtPoint(x, y)
    if (messageId === null || messageId === lastHoveredMessageId) return
    lastHoveredMessageId = messageId
    mouseDragged = true
    chatStore.setDynamicRangeSelection(startSelectionId, messageId, rangeGesture)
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
    } else if (st > lastScrollTop + 2) {
        isScrollingUp.value = false
        clearTimeout(scrollUpTimer)
    }
    lastScrollTop = Math.max(0, st)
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

const handleChatScroll = () => {
    const programmatic = virtualWindow.syncScroll()
    if (!programmatic) {
        handleScrollDirection()
        keepScrollPinnedToBottom.value = getChatBottomGap() <= 4
        userScrolled = true
    }

    if (scrollRaf) return
    scrollRaf = requestAnimationFrame(async () => {
        scrollRaf = null
        const genuineScroll = userScrolled
        userScrolled = false
        const el = chatBodyRef.value
        if (!el) return

        const bottomGap = getChatBottomGap()
        showScrollToBottomBtn.value = bottomGap > 200
        if (chatStore.isLoadingMessages || el.scrollHeight <= el.clientHeight + 20) return

        if (genuineScroll && el.scrollTop < 150) {
            keepScrollPinnedToBottom.value = false
            await chatStore.loadMessages({ direction: 'older' })
        } else if (bottomGap < 150 && (genuineScroll || keepScrollPinnedToBottom.value)) {
            await chatStore.loadMessages({ direction: 'newer' })
        }
    })
}

const messagesById = computed(() => new Map(chatStore.messages.map((message) => [Number(message.id), message])))
const { refresh: observeMessageVisibility, disconnect: disconnectVisibility, directive: vMessageVisibility } =
    createMessageVisibility({
        getRoot: () => chatBodyRef.value,
        getChatId: () => chatStore.currentChat?.id,
        onVisible: (messageId) => {
            const message = messagesById.value.get(messageId)
            if (message?.direction === 'from' && !(message.read_by_me ?? message.read) && !readingIds.has(messageId)) {
                pendingReadIds.add(messageId)
                scheduleMarkAsRead()
            }
        }
    })

const scheduleMarkAsRead = () => {
    if (readTimeout) return

    const chatId = chatStore.currentChat?.id
    readTimeout = setTimeout(async () => {
        readTimeout = null
        const ids = Array.from(pendingReadIds)
        pendingReadIds.clear()
        if (!ids.length || chatStore.currentChat?.id !== chatId || document.hidden) return

        ids.forEach((id) => readingIds.add(id))
        let confirmed
        try {
            confirmed = await chatStore.markMessagesAsRead(chatId, ids)
        } finally {
            ids.forEach((id) => readingIds.delete(id))
        }
        if (chatStore.currentChat?.id !== chatId) return
        if (confirmed.length === ids.length) {
            readRetries = 0
        } else if (readRetries < 3 && !readRetryTimeout && !document.hidden && navigator.onLine !== false) {
            readRetryTimeout = setTimeout(() => {
                readRetryTimeout = null
                readRetries++
                observeMessageVisibility()
            }, 2000 * (readRetries + 1))
        }
    }, 500)
}

const clearPendingReads = () => {
    clearTimeout(readTimeout)
    clearTimeout(readRetryTimeout)
    readTimeout = readRetryTimeout = null
    readRetries = 0
    pendingReadIds.clear()
}

const scrollToBottom = async () => {
    keepScrollPinnedToBottom.value = true
    showScrollToBottomBtn.value = false
    await nextTick()
    return virtualWindow.scrollToEnd()
}

async function jumpToLatest() {
    const generation = ++jumpGeneration
    const targetChat = chatId.value
    if (!await chatStore.loadLatestMessages()) return
    if (generation !== jumpGeneration || targetChat !== chatId.value) return
    await scrollToBottom()
}

async function scrollToMessage(messageId, { loadIfMissing = false } = {}) {
    if (!messageId) return
    const generation = ++jumpGeneration
    const targetChat = chatId.value
    const key = messageRowKey(messageId)
    keepScrollPinnedToBottom.value = false

    if (!virtualWindow.layout.value.indexes.has(key) && loadIfMissing) {
        await chatStore.loadMessageContext(messageId)
        await nextTick()
    }
    if (generation !== jumpGeneration || targetChat !== chatId.value) return

    const target = await virtualWindow.scrollToRow(key)
    if (!target || generation !== jumpGeneration || targetChat !== chatId.value) return

    clearTimeout(highlightTimer)
    highlightedMessageId.value = String(messageId)
    highlightTimer = window.setTimeout(() => {
        highlightedMessageId.value = null
    }, 1400)
}

function handleMediaLoaded() {
    virtualWindow.measureMountedRows()
    if (keepScrollPinnedToBottom.value) void virtualWindow.scrollToEnd()
}

onMounted(() => {
    observeMessageVisibility()
    document.addEventListener('visibilitychange', observeMessageVisibility)
    window.addEventListener('online', observeMessageVisibility)
    window.addEventListener('mouseup', handleMouseUp)
    window.addEventListener('mousemove', handleMouseMove)
    window.addEventListener('blur', handleMouseUp)
})

onUnmounted(() => {
    disconnectVisibility()
})

onBeforeUnmount(() => {
    jumpGeneration++
    clearPendingReads()
    document.removeEventListener('visibilitychange', observeMessageVisibility)
    window.removeEventListener('online', observeMessageVisibility)
    clearTimeout(scrollUpTimer)
    scrollUpTimer = null
    stopAutoScroll()
    if (scrollRaf) {
        cancelAnimationFrame(scrollRaf)
        scrollRaf = null
    }
    clearTimeout(highlightTimer)
    clearTimeout(longPressTimer)
    window.removeEventListener('mouseup', handleMouseUp)
    window.removeEventListener('mousemove', handleMouseMove)
    window.removeEventListener('blur', handleMouseUp)
})

watch(chatId, () => {
    clearPendingReads()
    handleMouseUp()
    handleTouchEnd()
    keepScrollPinnedToBottom.value = true
    jumpGeneration++
    clearTimeout(highlightTimer)
    highlightedMessageId.value = null
    showScrollToBottomBtn.value = false
    lastScrollTop = 0
    isScrollingUp.value = false
}, { flush: 'sync' })
watch(() => chatStore.currentChat?.id, observeMessageVisibility, { flush: 'post' })

// Expose public methods to the parent
defineExpose({
    scrollToBottom,
    scrollToMessage,
    pauseBottomPin: () => { keepScrollPinnedToBottom.value = false },
    keepScrollPinnedToBottom,
    isChatNearBottom
})
</script>

<template>
    <div class="chat__message-area f fdc" :style="{ '--chat-composer-inset': `${bottomInset}px` }">
        <transition name="k-fade">
            <AppButton
                v-if="showScrollToBottomBtn || chatStore.hasMoreNewMessages"
                variant="unstyled"
                icon-only
                aria-label="К последним сообщениям"
                class="message__to__bottom pointer u__s f faic fjcc"
                icon="arrow-down"
                :icon-size="18"
                @click="jumpToLatest"
            />
        </transition>
        <div
            ref="chatBodyRef"
            class="chat__body message__date__group f fdc fjcs g6 relative scrollbar"
            :class="{ 'is-selecting': chatStore.getSelectedMessages.length > 0 }"
            @scroll.passive="handleChatScroll"
            @click.capture="suppressSelectionClick"
            @mousedown.capture="handleMouseDown"
            @touchstart.capture.passive="handleTouchStart"
            @contextmenu.capture="suppressSelectionContextMenu"
            @contextmenu="handleWrapperContextMenu($event)"
            @touchmove.capture="handleTouchMove"
            @touchend.capture="handleTouchEnd"
            @touchcancel.capture="handleTouchEnd"
        >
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
            <div v-else ref="virtualContentRef" class="message-virtual-content">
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
                <MessageRows
                    :rows="visibleRows"
                    :range="range"
                    :highlighted-message-id="highlightedMessageId"
                    :measure-directive="measureDirective"
                    :search-result-ids="searchResultIds"
                    :active-search-result-id="activeSearchResultId"
                    :visibility-directive="vMessageVisibility"
                    @media-loaded="handleMediaLoaded"
                    @reply-to-message="emit('reply-to-message', $event)"
                    @scroll-to-message="scrollToMessage($event, { loadIfMissing: true })"
                />
            </div>
        </div>
    </div>
</template>

<style scoped>
.chat__body {
    overflow-anchor: none;
}

.message-virtual-content {
    flex: 0 0 auto;
    width: 100%;
    min-width: 0;
}
</style>
