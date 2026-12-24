import { onBeforeUnmount, onMounted, ref, watch } from 'vue'

const MESSAGE_INTERVAL = 6000
const CHAT_LIST_INTERVAL = 30000
const MAX_RETRY_INTERVAL = 60000

export function useChatPolling(chatStore, activeChatId, enabled = () => true) {
    const connectionInterrupted = ref(false)
    let timer
    let request
    let chatListDueAt = 0
    let retryDelay = 0

    const canPoll = () => enabled() && chatStore.currentUser && !document.hidden && navigator.onLine !== false

    const pause = () => {
        clearTimeout(timer)
        request?.abort()
        request = null
    }

    async function refresh() {
        clearTimeout(timer)
        if (request || !canPoll()) return

        const controller = new AbortController()
        request = controller
        const { signal } = controller
        let delay

        try {
            let refreshedList = false
            if (Date.now() >= chatListDueAt) {
                const updated = await chatStore.fetchChats({ signal, background: true, notifyCurrentChat: !activeChatId.value })
                if (signal.aborted) return
                if (!updated) throw new Error('Не удалось обновить список чатов')
                chatListDueAt = Date.now() + CHAT_LIST_INTERVAL
                refreshedList = true
            }
            if (activeChatId.value && (await chatStore.pollCurrentChat(signal, refreshedList))) {
                delay = 2000
            }
            if (signal.aborted) return
            retryDelay = 0
            connectionInterrupted.value = false
        } catch {
            if (signal.aborted) return
            retryDelay = Math.min(
                MAX_RETRY_INTERVAL,
                retryDelay ? retryDelay * 2 : MESSAGE_INTERVAL
            )
            delay = retryDelay
            connectionInterrupted.value = true
        } finally {
            if (request === controller) {
                request = null
                if (canPoll()) {
                    const interval = activeChatId.value ? MESSAGE_INTERVAL : CHAT_LIST_INTERVAL
                    timer = setTimeout(refresh, (delay ?? interval) + Math.random() * 750)
                }
            }
        }
    }

    const resume = () => {
        if (!canPoll()) {
            pause()
            if (navigator.onLine === false) connectionInterrupted.value = true
            return
        }
        chatListDueAt = 0
        void refresh()
    }

    watch(
        () => chatStore.currentUser,
        () => {
            pause()
            resume()
        }
    )
    watch(activeChatId, () => {
        if (!retryDelay) void refresh()
    })
    watch(enabled, () => {
        pause()
        resume()
    })

    onMounted(() => {
        document.addEventListener('visibilitychange', resume)
        window.addEventListener('online', resume)
        window.addEventListener('offline', resume)
        resume()
    })
    onBeforeUnmount(() => {
        document.removeEventListener('visibilitychange', resume)
        window.removeEventListener('online', resume)
        window.removeEventListener('offline', resume)
        pause()
    })

    return { connectionInterrupted }
}
