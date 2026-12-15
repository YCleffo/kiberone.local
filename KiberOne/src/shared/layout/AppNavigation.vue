<script setup>
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useNavigationShadow } from '@/shared/lib/composables/useNavigationShadow.js'
import { isAdminRole } from '@/features/auth/lib/roleLabels.js'
import AppTooltip from '@/shared/ui/feedback/messaging/AppTooltip.vue'

const props = defineProps({
    type: {
        type: String,
        default: 'pc' // 'pc' or 'mobile'
    },
    role: {
        type: String,
        default: 'tutor' // 'tutor' | 'student' | 'parent'
    }
})

const attendanceStore = useAttendanceStore()
const modalStore = useModalStore()
const chatStore = useChatStore()
const userStore = useUserStore()
const router = useRouter()
const unreadChatsCount = computed(() => chatStore.unreadChatsCount)

const absentCount = computed(() => {
    return (
        attendanceStore.attendance?.filter((r) => r.absent === 1 && r.restorative === 0).length || 0
    )
})

const isFullscreen = computed(() => modalStore.isFullScreen)

const {
    moveX,
    moveY,
    isVisible,
    isPreview,
    isPressed,
    shadowWidth,
    shadowWidthMobile,
    updateShadow,
    updateShadowMobile,
    resetShadow,
    clickShadow,
    clickShadowUp,
    clickShadowMobile,
    clickShadowUpMobile
} = useNavigationShadow()

const navItems = computed(() => {
    if (props.role === 'tutor') {
        const items = [
            {
                text: 'Календарь',
                to: '/home',
                icon: 'calendar'
            },
            {
                text: 'Посещаемость',
                to: '/attendance',
                icon: 'attendance'
            },
            {
                text: 'Восстановительные — ' + absentCount.value,
                to: '/restorative',
                icon: 'restorative',
                onMouseEnter: () => attendanceStore.refreshNavigationStats()
            },
            {
                text: 'Чат',
                to: '/chat',
                icon: 'chat'
            },
            {
                text: 'Домашние задания',
                to: '/homework-tutor',
                icon: 'homework',
                iconMobile: 'homework'
            }
        ]

        if (isAdminRole(userStore.user?.role)) {
            items.push({
                text: 'Администрирование',
                to: '/administration',
                icon: 'admin-panel'
            })
        }

        return items
    } else {
        const isParent = props.role === 'parent'
        const items = [
            {
                text: isParent ? 'Кабинет' : 'Сводка',
                to: isParent ? '/parent-home' : '/student-home',
                icon: 'calendar'
            },
            {
                text: 'Успеваемость',
                to: '/progress',
                icon: 'module'
            },
            {
                text: 'ДЗ',
                to: isParent ? '/homework-parent' : '/homework-student',
                icon: 'homework',
                iconMobile: 'homework'
            }
        ]
        if (!isParent) {
            items.push({
                text: 'Кибероны',
                to: '/cyberon',
                icon: 'cyberon'
            })
            items.push({
                text: 'Настройки',
                to: '/settings',
                icon: 'settings'
            })
            items.push({
                text: 'Чат',
                to: '/chat',
                icon: 'chat'
            })
        }
        return items
    }
})

const navigateTo = (to, event) => {
    event?.preventDefault?.()
    void router.push(to)
}

defineEmits(['open-top-menu'])
</script>

<template>
    <div
        v-if="type === 'pc' && !isFullscreen"
        class="nav__links f relative u__s"
        @mouseleave="resetShadow"
    >
        <AppTooltip
            v-for="item in navItems"
            :key="item.to"
            :text="item.text"
            class="nav__link nav__link__a__pc f faic fjcc"
            @mouseup="clickShadowUp"
            @mousedown="clickShadow"
            @mouseleave="resetShadow"
            @mouseenter="
                (e) => {
                    updateShadow(e)
                    if (item.onMouseEnter) item.onMouseEnter()
                }
            "
        >
            <RouterLink
                :to="item.to"
                class="nav__link__a f faic fjcc h-100"
                @click="navigateTo(item.to, $event)"
            >
                <div class="nav-icon-wrap">
                    <AppIcon :name="item.icon" size="36" stroke-width="1" />
                    <span
                        v-if="item.to === '/chat' && unreadChatsCount > 0"
                        class="nav-chat-badge f faic fjcc"
                    >
                        {{ unreadChatsCount }}
                    </span>
                </div>
            </RouterLink>
        </AppTooltip>
        <span
            class="nav__shadow"
            :class="{
                nav__shadow__visible: !isVisible,
                'nav__shadow--preview': isPreview,
                'nav__shadow--pressed': isPressed
            }"
            :style="{ left: moveX, width: shadowWidth }"
        />
    </div>

    <div v-if="type === 'mobile' && !isFullscreen" class="nav__mobile f faic u__s">
        <div class="nav__mobile__links f fdc faic fjcc relative" @mouseleave="resetShadow">
            <AppTooltip
                v-for="item in navItems"
                :key="item.to"
                :text="item.text"
                placement="right"
                class="nav__link nav__link__a__mob f faic fjcc"
                @mouseleave="resetShadow"
                @mouseenter="
                    (e) => {
                        updateShadowMobile(e)
                        if (item.onMouseEnter) item.onMouseEnter()
                    }
                "
                @mousedown="clickShadowMobile"
                @mouseup="clickShadowUpMobile"
            >
                <RouterLink
                    :to="item.to"
                    class="nav__link__a f faic fjcc h-100 w-100"
                    @click="navigateTo(item.to, $event)"
                >
                    <div class="nav-icon-wrap">
                        <AppIcon :name="item.iconMobile || item.icon" />
                        <span
                            v-if="item.to === '/chat' && unreadChatsCount > 0"
                            class="nav-chat-badge f faic fjcc"
                        >
                            {{ unreadChatsCount }}
                        </span>
                    </div>
                </RouterLink>
            </AppTooltip>
            <span
                class="nav__shadow__mobile"
                :class="{
                    nav__shadow__visible: !isVisible,
                    'nav__shadow--preview': isPreview,
                    'nav__shadow--pressed': isPressed
                }"
                :style="{ top: moveY, height: shadowWidthMobile }"
            />
        </div>
    </div>
</template>
<style scoped>
.nav-icon-wrap {
    position: relative;
    display: inline-flex;
}

.nav-chat-badge {
    position: absolute;
    top: -4px;
    right: -8px;
    min-width: 16px;
    height: 16px;
    padding: 0 var(--padding-6);
    border-radius: var(--border-radius-30);
    background: var(--red-bridge);
    color: var(--white);
    font-size: 10px;
    font-weight: 700;
    line-height: 1;
    box-shadow: 0 0 8px var(--red-bridge-mutted-35);
}
</style>
