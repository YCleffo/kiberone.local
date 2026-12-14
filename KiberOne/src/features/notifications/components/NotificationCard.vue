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
            <div class="history-item__icon f faic fjcc">
                <AppIcon name="notification" size="22" />
            </div>
            <div class="history-item__text f fdc g4">
                <span class="history-item__type">{{ formatNotificationType(item.type) }}</span>
                <span class="history-item__message">{{ formatNotificationPayload(item) }}</span>
            </div>
        </div>
        <div class="history-item__meta f fdc faie g4">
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
                class="history-item__badge if-center"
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
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    color: var(--blue__white);
    margin-bottom: 4px;
    letter-spacing: 0.5px;
}

.notification-text {
    font-size: 14px;
    color: var(--blue__white);
    line-height: 1.4;
    margin-bottom: 6px;
}

.notification-time {
    font-size: 11px;
    color: var(--text-secondary);
}

.notification-link {
    margin-top: var(--padding-6);
    align-self: flex-start;
    color: var(--interactive-color);
    font-size: 12px;
    font-weight: 700;
    text-decoration: underline;
}

.history-item__link {
    font-size: 12px;
    font-weight: 700;
    color: var(--interactive-color);
    text-decoration: underline;
}

.history-item.unread .history-item__link {
    color: var(--white);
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
