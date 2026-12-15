<script setup>
import { computed } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import NotificationCard from '@/features/notifications/components/NotificationCard.vue'

const props = defineProps({
    notifications: {
        type: Array,
        default: () => []
    },
    unreadCount: {
        type: Number,
        default: 0
    },
    previewLimit: {
        type: Number,
        default: 5
    },
    align: {
        type: String,
        default: 'right',
        validator: (value) => ['left', 'right'].includes(value)
    }
})

const emit = defineEmits(['mark-all', 'select', 'view-all'])

const previewNotifications = computed(() => props.notifications.slice(0, props.previewLimit))
</script>

<template>
    <div
        class="notifications-dropdown f fdc"
        :class="{ 'notifications-dropdown--left': align === 'left' }"
    >
        <div class="header-title f fjcsb faic">
            <h4>Уведомления</h4>
            <AppButton v-if="unreadCount > 0" class="mark-all-btn" @click="emit('mark-all')">
                Прочитать все
            </AppButton>
        </div>

        <div v-if="notifications.length > 0" class="notifications-list scrollbar">
            <NotificationCard
                v-for="item in previewNotifications"
                :key="item.id"
                :item="item"
                variant="dropdown"
                @select="emit('select', $event)"
            />
        </div>

        <div v-else class="notifications-empty f fdc faic fjcc g6">
            <AppIcon name="notification" size="28" />
            <span>Нет уведомлений</span>
        </div>

        <div v-if="notifications.length > 0" class="notifications-footer">
            <AppButton
                variant="primary"
                class="notifications-view-all w-100"
                @click="emit('view-all')"
            >
                Смотреть всё
            </AppButton>
        </div>
    </div>
</template>

<style scoped>
.notifications-dropdown {
    position: absolute;
    top: 100%;
    margin-top: 12px;
    right: 0;
    width: 320px;
    max-height: 460px;
    background: var(--surface-primary);
    border-radius: var(--border-radius-20);
    box-shadow: 0 16px 36px var(--black-solid-mutted-15);
    z-index: 999;
    overflow: hidden;
}

.notifications-dropdown--left {
    right: auto;
    left: 0;
}

.header-title {
    padding: var(--padding-12) var(--padding-24);
    background: var(--transparent__gray);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.mark-all-btn {
    background: var(--transparent);
    color: var(--blue__white);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    padding: 0;
    transition: opacity var(--motion-duration-standard);
}

.mark-all-btn:hover {
    opacity: 0.8;
}

.notifications-list {
    overflow-y: auto;
    max-height: 300px;
}

.notifications-empty {
    min-height: 120px;
    padding: var(--padding-24) var(--padding-24);
    text-align: center;
    color: var(--blue__white);
    font-size: 14px;
    font-weight: 600;
    display: flex;
    align-items: center;
    justify-content: center;
}

.notifications-empty svg {
    opacity: 0.8;
}

.notifications-footer {
    padding: var(--padding-12);
    background: var(--transparent__gray);
}

.notifications-view-all {
    height: 42px;
    border-radius: var(--border-radius-30);
    font-size: 13px;
    font-weight: 700;
}
</style>
