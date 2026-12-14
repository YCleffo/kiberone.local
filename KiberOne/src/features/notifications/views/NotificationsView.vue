<script setup>
import { computed, onMounted } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { useNotificationsStore } from '@/features/notifications/stores/notificationsStore.js'
import {
    formatNotificationPayload,
    formatNotificationTime,
    formatNotificationType,
    isNotificationUnread
} from '@/features/notifications/lib/notificationsFormatter.js'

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
        <div class="notifications-toolbar f fjcsb faic g12 fw-w">
            <div class="notifications-summary f faic g6 fw-w">
                <div class="summary-chip if faic fjcsb g12">
                    <span>Всего</span>
                    <strong>{{ notifications.length }}</strong>
                </div>
                <div class="summary-chip summary-chip--unread if faic fjcsb g12">
                    <span>Новые</span>
                    <strong>{{ unreadNotifications.length }}</strong>
                </div>
            </div>

            <AppButton variant="primary" class="h-55" :disabled="unreadNotifications.length === 0" @click="markAllAsRead">
                Прочитать все
            </AppButton>
        </div>

        <AppLoading v-if="notificationsStore.isLoading && notifications.length === 0"
            text="Загрузка уведомлений..." class="notifications-state fdc" />

        <AppEmptyState
            v-else-if="notifications.length === 0"
            icon="notification"
            :icon-size="42"
            title="Нет уведомлений"
            class="notifications-state"
        />

        <div v-else class="notifications-history f fdc g12">
            <AppButton v-for="item in notifications" :key="item.id" class="history-item f faic fjcsb g24"
                :class="{ unread: isNotificationUnread(item) }" @click="markOneAsRead(item)">
                <div class="history-item__main f faic g12">
                    <div class="history-item__icon f faic fjcc">
                        <AppIcon name="notification" size="22" />
                    </div>
                    <div class="history-item__text f fdc g4">
                        <span class="history-item__type">{{
                            formatNotificationType(item.type)
                        }}</span>
                        <span class="history-item__message">{{
                            formatNotificationPayload(item)
                        }}</span>
                    </div>
                </div>
                <div class="history-item__meta f fdc faie g4">
                    <span class="history-item__time">{{
                        formatNotificationTime(item.created_at)
                    }}</span>
                    <AppBadge v-if="isNotificationUnread(item)" variant="primary" size="sm" class="history-item__badge if-center">
                        Новое
                    </AppBadge>
                </div>
            </AppButton>
        </div>
    </div>
</template>
<style scoped>
.notifications-page {
    color: var(--blue__white);
}

.notifications-toolbar {
    width: 100%;
}

.notifications-summary {
    min-width: 0;
}

.summary-chip {
    min-width: 120px;
    height: 54px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--white-mutted-1) inset;
    color: var(--blue__white);
    align-items: center;
    justify-content: space-between;
    gap: var(--gap-12);
}

.summary-chip span {
    font-size: 13px;
    font-weight: 600;
    opacity: 0.72;
}

.summary-chip strong {
    font-size: 24px;
    line-height: 1;
}

.summary-chip--unread {
    background: var(--main-color);
    color: var(--white);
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

.history-item {
    width: 100%;
    min-height: 82px;
    padding: var(--padding-12) var(--padding-12);
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--white-mutted-1) inset;
    color: var(--blue__white);
    cursor: pointer;
    text-align: left;
    transition:
        background-color var(--app-transition-speed),
        box-shadow var(--app-transition-speed),
        transform var(--app-transition-speed);
}

.history-item:hover {
    background: var(--surface-primary);
    box-shadow: 0 0 0 2px var(--blue__white) inset;
}

.history-item.unread {
    background: var(--main-color);
    color: var(--white);
    box-shadow: none;
}

.history-item.unread:hover {
    background: var(--main-color);
    box-shadow: 0 0 0 2px var(--white) inset;
}

.history-item__main {
    min-width: 0;
}

.history-item__icon {
    width: 42px;
    height: 42px;
    border-radius: var(--border-radius-50);
    flex-shrink: 0;
    background: var(--white-mutted-1);
}

.history-item.unread .history-item__icon {
    background: var(--white-mutted-3);
}

.history-item__text {
    min-width: 0;
}

.history-item__type {
    font-size: 12px;
    font-weight: 800;
    text-transform: uppercase;
}

.history-item__message {
    font-size: 15px;
    line-height: 1.35;
    overflow-wrap: anywhere;
}

.history-item__meta {
    flex-shrink: 0;
    min-width: 132px;
    text-align: right;
}

.history-item__time {
    font-size: 12px;
    opacity: 0.72;
}

.history-item__badge {
    height: 24px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    color: var(--blue__white);
    font-size: 11px;
    font-weight: 800;
    align-items: center;
    justify-content: center;
}

@media all and (max-width: 768px) {
    .notifications-toolbar {
        align-items: stretch;
    }

    .notifications-summary,
    .notifications-toolbar .btn {
        width: 100%;
    }

    .summary-chip {
        flex: 1;
        min-width: 0;
    }

    .history-item {
        align-items: flex-start;
        flex-direction: column;
        gap: var(--gap-12);
    }

    .history-item__meta {
        width: 100%;
        min-width: 0;
        align-items: flex-start;
        text-align: left;
    }
}
</style>
