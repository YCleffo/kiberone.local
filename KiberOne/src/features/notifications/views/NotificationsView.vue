<script setup>
import { usePageActions } from '@/shared/ui/navigation/stores/quickActionsStore.js'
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

usePageActions(
    { id: 'notifications-refresh', label: 'Обновить уведомления', icon: 'refresh', action: () => notificationsStore.fetchNotifications() },
    {
        id: 'notifications-read',
        label: 'Прочитать все',
        icon: 'check-double',
        action: markAllAsRead,
        get hidden() { return !unreadNotifications.value.length }
    }
)
</script>

<template>
    <div class="notifications-page f fdc g24">
        <NotificationsToolbar
            v-if="notifications.length"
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
            v-else-if="notificationsStore.loadError && !notifications.length"
            title="Не удалось загрузить уведомления"
            action-text="Повторить"
            @action-click="notificationsStore.fetchNotifications()"
        />
        <AppEmptyState
            v-else-if="notifications.length === 0"
            icon="notification"
            :icon-size="42"
            title="Нет уведомлений"
            class="notifications-state"
        />

        <div v-else class="notifications-history scrollbar f fdc g12">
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
    height: 100%;
    min-height: 0;
    color: var(--interactive-color);
}

.notifications-state {
    flex: 1 1 auto;
    min-height: 220px;
    padding: var(--padding-16);
    border-radius: var(--ui-radius);
    text-align: center;
    color: var(--interactive-color);
}

.notifications-state h3 {
    margin: 0;
    font-size: var(--font-size-14);
    font-weight: 700;
    color: var(--interactive-color);
}

.notifications-history {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    gap: var(--gap-8);
    padding: 0 var(--padding-4) var(--padding-84) 0;
}

@container page (max-width: 768px) {
    .notifications-page {
        gap: var(--gap-12);
    }

    .notifications-state {
        border-radius: var(--ui-radius);
    }
}
</style>
