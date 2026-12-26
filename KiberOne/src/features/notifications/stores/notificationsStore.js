import { isStudentAccount } from '@/shared/lib/roleLabels.js'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'

const extractListPayload = (body) => {
    if (!body || body.success === false) return null
    const payload = body.data ?? body
    if (Array.isArray(payload)) {
        return {
            notifications: payload,
            unreadCount: Number(body.unreadCount ?? body.unread_count ?? 0)
        }
    }
    const list = Array.isArray(payload?.notifications)
        ? payload.notifications
        : Array.isArray(payload?.items)
          ? payload.items
          : Array.isArray(payload?.list)
            ? payload.list
            : null
    if (list) {
        return {
            notifications: list,
            unreadCount: Number(
                payload.unreadCount ??
                    payload.unread_count ??
                    body.unreadCount ??
                    body.unread_count ??
                    0
            )
        }
    }
    return null
}

const resolveNotificationEndpoints = () => {
    const authStore = useAuthStore()
    const account = authStore.account || {}
    const actorType = account.actor_type
    const role = account.role
    const isParent = actorType === 'parent' || role === 'parent' || role === 'Родитель'
    const isStudent = isStudentAccount(account)
    if (isParent || isStudent) {
        return {
            list: apiConfig.notificationsUser,
            read: apiConfig.readNotificationUser
        }
    }
    return {
        list: apiConfig.notifications,
        read: apiConfig.readNotification
    }
}

export const useNotificationsStore = defineStore('notifications', () => {
    const notifications = ref([])
    const unreadCount = ref(0)
    const isLoading = ref(false)
    const loadError = ref(false)
    let fetchPromise = null
    let generation = 0

    const fetchNotifications = async (options = {}) => {
        const silent = options.silent === true
        if (fetchPromise) return fetchPromise
        const currentGeneration = generation
        if (!silent) isLoading.value = true
        fetchPromise = (async () => {
            try {
                const endpoints = resolveNotificationEndpoints()
                const response = await api.get(endpoints.list)
                if (currentGeneration !== generation) return
                const data = extractListPayload(response.data)
                loadError.value = !data
                if (data) {
                    notifications.value = data.notifications
                    unreadCount.value = data.unreadCount
                }
            } catch (error) {
                if (currentGeneration !== generation) return
                loadError.value = true
                schoolConsole.error('Не удалось загрузить уведомления', error)
                if (!silent) {
                    useToastStore().addToast({
                        groupKey: 'notifications-load-error',
                        message: 'Не удалось загрузить уведомления'
                    })
                }
            } finally {
                if (currentGeneration === generation) {
                    fetchPromise = null
                    if (!silent) isLoading.value = false
                }
            }
        })()
        return fetchPromise
    }

    const markAsRead = async (id = null) => {
        try {
            const payloadId = id ? Number(id) : 0
            const endpoints = resolveNotificationEndpoints()
            const response = await api.post(endpoints.read, { id: payloadId })
            if (response.data?.success !== false) {
                if (payloadId) {
                    const item = notifications.value.find((n) => Number(n.id) === payloadId)
                    if (item && Number(item.is_read) === 0) {
                        item.is_read = 1
                    }
                } else {
                    notifications.value.forEach((n) => {
                        n.is_read = 1
                    })
                }
                const unread =
                    response.data?.data?.unreadCount ??
                    response.data?.data?.unread_count ??
                    response.data?.unreadCount ??
                    response.data?.unread_count
                if (unread !== undefined && unread !== null) {
                    unreadCount.value = Number(unread)
                } else if (!payloadId) {
                    unreadCount.value = 0
                } else {
                    unreadCount.value = Math.max(0, unreadCount.value - 1)
                }
                if (!payloadId) {
                    useToastStore().addToast({ message: 'Все уведомления прочитаны' })
                }
            }
        } catch (error) {
            schoolConsole.error('Не удалось отметить уведомления прочитанными', error)
            useToastStore().addToast({
                groupKey: 'notifications-read-error',
                message: 'Не удалось обновить уведомления'
            })
        }
    }

    const reset = () => {
        generation += 1
        notifications.value = []
        unreadCount.value = 0
        isLoading.value = false
        loadError.value = false
        fetchPromise = null
    }

    return {
        notifications,
        unreadCount,
        isLoading,
        loadError,
        fetchNotifications,
        markAsRead,
        reset
    }
})
