<script setup>
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import {
    formatNotificationPayload,
    formatNotificationTime,
    formatNotificationType,
    getNotificationLink,
    isNotificationUnread
} from '@/features/notifications/lib/notificationsFormatter.js'

const props = defineProps({
    item: {
        type: Object,
        required: true
    },
    variant: {
        type: String,
        default: 'dropdown',
        validator: (value) => ['dropdown', 'page'].includes(value)
    }
})

const emit = defineEmits(['select'])

const router = useRouter()
const authStore = useAuthStore()

const currentRole = computed(() => {
    const account = authStore.account || {}
    const actorType = account.actor_type
    const role = account.role
    if (actorType === 'parent' || role === 'parent' || role === 'Родитель') return 'parent'
    if (actorType === 'student' || role === 'Ученик' || role === 'student') return 'student'
    return 'tutor'
})

const linkTarget = computed(() => getNotificationLink(props.item, currentRole.value))

const handleClick = () => {
    emit('select', props.item)
    if (linkTarget.value) {
        void router.push(linkTarget.value)
    }
}

const handleLinkClick = () => {
    emit('select', props.item)
}
</script>

<template>
    <article
        v-if="variant === 'page'"
        class="history-item f faic fjcsb g24"
        :class="{ unread: isNotificationUnread(item) }"
        role="button"
        tabindex="0"
        @click="handleClick"
        @keydown.enter.prevent="handleClick"
        @keydown.space.prevent="handleClick"
    >
        <div class="history-item__main f faic g12">
            <div class="history-item__icon f faic fjcc f-sh">
                <AppIcon name="notification" size="22" />
            </div>
            <div class="history-item__text f fdc g4">
                <span class="history-item__type">{{ formatNotificationType(item.type) }}</span>
                <span class="history-item__message">{{ formatNotificationPayload(item) }}</span>
            </div>
        </div>
        <div class="history-item__meta f fdc faie g4 f-sh">
            <span class="history-item__time">{{ formatNotificationTime(item.created_at) }}</span>
            <RouterLink
                v-if="linkTarget"
                :to="linkTarget"
                class="history-item__link"
                @click.stop="handleLinkClick"
            >
                Открыть
            </RouterLink>
            <AppBadge
                v-if="isNotificationUnread(item)"
                variant="primary"
                size="sm"
                pill
                class="history-item__badge"
            >
                Новое
            </AppBadge>
        </div>
    </article>

    <div
        v-else
        class="notification-item f fdc"
        :class="{ unread: isNotificationUnread(item) }"
        role="button"
        tabindex="0"
        @click="handleClick"
        @keydown.enter.prevent="handleClick"
        @keydown.space.prevent="handleClick"
    >
        <span class="notification-type">{{ formatNotificationType(item.type) }}</span>
        <span class="notification-text">{{ formatNotificationPayload(item) }}</span>
        <span class="notification-time">{{ formatNotificationTime(item.created_at) }}</span>
        <RouterLink
            v-if="linkTarget"
            :to="linkTarget"
            class="notification-link"
            @click.stop="handleLinkClick"
        >
            Перейти к ДЗ
        </RouterLink>
    </div>
</template>

<style scoped>
.notification-item {
    padding: var(--padding-12) var(--padding-24);
    cursor: pointer;
    transition: background var(--motion-duration-standard);
    text-align: left;
    display: flex;
    flex-direction: column;
}

.notification-item:hover {
    background: var(--white-mutted-1);
}

.notification-item.unread {
    background: var(--main-color-mutted-1);
    box-shadow: inset 3px 0 0 var(--blue__white);
}

.notification-item.unread:hover {
    background: var(--main-color-mutted-2);
}

.notification-type {
    font-size: var(--font-size-11);
    font-weight: 700;
    text-transform: uppercase;
    color: var(--blue__white);
    margin-bottom: 4px;
    letter-spacing: 0.5px;
}

.notification-text {
    font-size: var(--font-size-14);
    color: var(--blue__white);
    line-height: 1.4;
    margin-bottom: 6px;
}

.notification-time {
    font-size: var(--font-size-11);
    color: var(--text-secondary);
}

.notification-link {
    margin-top: var(--padding-6);
    align-self: flex-start;
    color: var(--interactive-color);
    font-size: var(--font-size-12);
    font-weight: 700;
    text-decoration: underline;
}

.history-item__link {
    font-size: var(--font-size-11);
    font-weight: 700;
    color: var(--interactive-color);
    text-decoration: underline;
}

.history-item.unread .history-item__link {
    color: var(--interactive-color);
}

.history-item {
    width: 100%;
    min-height: 64px;
    padding: var(--padding-10) var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
    color: var(--blue__white);
    cursor: pointer;
    text-align: left;
    align-items: center;
    gap: 12px;
    transition:
        background-color var(--app-transition-speed),
        box-shadow var(--app-transition-speed),
        transform var(--app-transition-speed);
}

.history-item:hover {
    background: var(--main-color-mutted-1);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-4);
}

.history-item.unread {
    background: var(--main-color-mutted-1);
    color: var(--blue__white);
    box-shadow: inset 0 0 0 2px var(--blue__white);
}

.history-item.unread:hover {
    background: var(--main-color-mutted-2);
    box-shadow: inset 0 0 0 2px var(--blue__white);
}

.history-item__main {
    min-width: 0;
    flex: 1 1 auto;
    gap: 10px;
}

.history-item__icon {
    width: 36px;
    height: 36px;
    border-radius: 100%;
    background: var(--main-color-mutted-1);
    color: var(--interactive-color);
    box-shadow: var(--shadow-outline-surface);
}

.history-item.unread .history-item__icon {
    background: var(--interactive-color);
    color: var(--white);
}

.history-item__text {
    min-width: 0;
    gap: 2px;
}

.history-item__type {
    font-size: var(--font-size-10);
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: var(--blue__white-mutted-7);
}

.history-item__message {
    font-size: var(--font-size-13);
    line-height: 1.35;
    font-weight: 600;
    overflow-wrap: anywhere;
    color: var(--blue__white);
}

.history-item__meta {
    min-width: 0;
    align-items: flex-end;
    gap: 4px;
    text-align: right;
}

.history-item__time {
    font-size: 10.5px;
    color: var(--blue__white-mutted-6);
    opacity: 1;
    white-space: nowrap;
}

@media (max-width: 768px) {
    .history-item {
        padding: var(--padding-10) var(--padding-12);
        gap: 8px;
        align-items: center;
        border-radius: var(--ui-radius);
    }

    .history-item__main {
        align-items: flex-start;
    }

    .history-item__icon {
        width: 32px;
        height: 32px;
    }

    .history-item__message {
        font-size: var(--font-size-12);
    }

    .history-item__meta {
        align-items: flex-end;
    }
}
</style>
