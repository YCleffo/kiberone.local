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
            <AppButton
                v-if="unreadCount > 0"
                variant="ghost"
                size="sm"
                class="mark-all-btn"
                @click="emit('mark-all')"
            >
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
                block
                class="notifications-view-all"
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
    margin-top: var(--padding-12);
    right: 0;
    width: 320px;
    max-height: 460px;
    background: var(--surface-primary);
    border-radius: var(--ui-radius);
    box-shadow:
        0 18px 44px var(--black-solid-mutted-25),
        0 4px 12px var(--black-solid-mutted-15),
        inset 0 0 0 1px var(--blue__white-mutted-2);
    z-index: 999;
    overflow: hidden;
}

.notifications-dropdown--left {
    right: auto;
    left: 0;
}

.header-title {
    padding: var(--padding-12) var(--padding-24);
    background: var(--surface-subtle);
    box-shadow: inset 0 -1px 0 var(--blue__white-mutted-1);
}

.notifications-list {
    overflow-y: auto;
    max-height: 300px;
}

.notifications-empty {
    min-height: 120px;
    padding: var(--padding-24) var(--padding-24);
    text-align: center;
    color: var(--interactive-color);
    font-size: var(--font-size-14);
    font-weight: 600;
}

.notifications-empty svg {
    opacity: 0.8;
}

.notifications-footer {
    padding: var(--padding-12);
    background: var(--surface-subtle);
    box-shadow: inset 0 1px 0 var(--blue__white-mutted-1);
}
</style>
