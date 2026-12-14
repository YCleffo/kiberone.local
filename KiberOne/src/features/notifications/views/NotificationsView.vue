<script setup>
import { computed, onMounted } from 'vue'
import { useNotificationsStore } from '@/features/notifications/stores/notificationsStore.js'
import { isNotificationUnread } from '@/features/notifications/lib/notificationsFormatter.js'
import NotificationCard from '@/features/notifications/components/NotificationCard.vue'
import NotificationsToolbar from '@/features/notifications/components/NotificationsToolbar.vue'

const notificationsStore = useNotificationsStore()

const notifications = computed(() => notificationsStore.notifications)
const unreadNotifications = computed(() => notifications.value.filter(isNotificationUnread))

const markAllAsRead = async () => {
    await notificationsStore.markAsRead()
}

const markOneAsRead = async (item) => {
    if (isNotificationUnread(item)) {
        await notificationsStore.markAsRead(item.id)
    }
}

onMounted(() => {
    notificationsStore.fetchNotifications()
})
</script>

<template>
    <div class="notifications-page f fdc g24">
        <NotificationsToolbar
            :total="notifications.length"
            :unread="unreadNotifications.length"
            @mark-all="markAllAsRead"
        />

        <AppLoading
            v-if="notificationsStore.isLoading && notifications.length === 0"
            text="Загрузка уведомлений..."
            class="notifications-state fdc"
        />

        <AppEmptyState
            v-else-if="notifications.length === 0"
            icon="notification"
            :icon-size="42"
            title="Нет уведомлений"
            class="notifications-state"
        />

        <div v-else class="notifications-history f fdc g12">
            <NotificationCard
                v-for="item in notifications"
                :key="item.id"
                :item="item"
                variant="page"
                @select="markOneAsRead"
            />
        </div>
    </div>
</template>

<style scoped>
.notifications-page {
    color: var(--blue__white);
}

.notifications-state {
    flex: 1;
    min-height: 320px;
    text-align: center;
    color: var(--blue__white);
}

.notifications-state h3 {
    margin: 0;
    font-size: 22px;
    font-weight: 700;
}

.notifications-history {
    overflow: auto;
    padding-right: var(--padding-6);
}
</style>
