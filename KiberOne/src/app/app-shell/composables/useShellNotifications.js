import { onBeforeUnmount, ref } from 'vue'
import { useNotificationsStore } from '@/features/notifications/stores/notificationsStore.js'

export function useShellNotifications({ isAuthenticated, openHistory: openHistoryHandler }) {
    const notificationsStore = useNotificationsStore()
    const isOpen = ref(false)
    const containerRef = ref(null)
    let intervalId = null

    const clear = () => {
        if (intervalId !== null) {
            clearInterval(intervalId)
            intervalId = null
        }
    }

    const start = () => {
        clear()
        if (!isAuthenticated.value) return
        notificationsStore.fetchNotifications({ silent: true })
        intervalId = setInterval(() => {
            if (isAuthenticated.value) {
                notificationsStore.fetchNotifications({ silent: true })
            } else {
                clear()
                notificationsStore.reset()
            }
        }, 60000)
    }

    const stop = () => {
        clear()
    }

    const toggle = () => {
        isOpen.value = !isOpen.value
        if (isOpen.value) {
            notificationsStore.fetchNotifications({ silent: true })
        }
    }

    const close = () => {
        isOpen.value = false
    }

    const markAllAsRead = async () => {
        await notificationsStore.markAsRead()
    }

    const markAsRead = async (item) => {
        await notificationsStore.markAsRead(item.id)
    }

    const openHistory = () => {
        close()
        openHistoryHandler()
    }

    const handleOutsideClick = (event) => {
        if (
            isOpen.value &&
            containerRef.value &&
            !containerRef.value.contains(event.target)
        ) {
            close()
        }
    }

    onBeforeUnmount(stop)

    return {
        notificationsStore,
        isOpen,
        containerRef,
        start,
        stop,
        clear,
        toggle,
        close,
        markAllAsRead,
        markAsRead,
        openHistory,
        handleOutsideClick
    }
}
