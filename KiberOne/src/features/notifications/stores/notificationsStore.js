import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'

export const useNotificationsStore = defineStore('notifications', () => {
    const notifications = ref([])
    const unreadCount = ref(0)
    const isLoading = ref(false)

    const fetchNotifications = async () => {
        isLoading.value = true
        try {
            const response = await api.get(apiConfig.notifications)
            if (response.data?.success) {
                notifications.value = response.data.data || []
                unreadCount.value = response.data.unreadCount || 0
            }
        } catch (error) {
            schoolConsole.error('Не удалось загрузить уведомления', error)
            useToastStore().addToast({
                groupKey: 'notifications-load-error',
                message: 'Не удалось загрузить уведомления',
                duration: 3500
            })
        } finally {
            isLoading.value = false
        }
    }

    const markAsRead = async (id = null) => {
        try {
            const response = await api.post(apiConfig.readNotification, { id })
            if (response.data?.success) {
                if (id) {
                    const item = notifications.value.find((n) => n.id === id)
                    if (item) {
                        item.is_read = 1
                    }
                } else {
                    notifications.value.forEach((n) => (n.is_read = 1))
                }
                unreadCount.value = response.data.unreadCount || 0
            }
        } catch (error) {
            schoolConsole.error('Не удалось отметить уведомления прочитанными', error)
            useToastStore().addToast({
                groupKey: 'notifications-read-error',
                message: 'Не удалось обновить уведомления',
                duration: 3500
            })
        }
    }

    return {
        notifications,
        unreadCount,
        isLoading,
        fetchNotifications,
        markAsRead
    }
})
