<script setup>
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useNavigationShadow } from '@/shared/lib/composables/useNavigationShadow.js'
import { studentPrimaryLinks } from './studentNavigation.js'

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
const router = useRouter()
const unreadChatsCount = computed(() => chatStore.unreadChatsCount)

const absentCount = computed(() => {
    return (
        attendanceStore.attendance?.filter((r) => r.absent === 1 && r.restorative === 0).length || 0
    )
})

const isFullscreen = computed(() => modalStore.isFullScreen)
const navigationRef = ref(null)

const {
    offset,
    size,
    isVisible,
    isPreview,
    isPressed,
    snapPosition,
    updateShadow,
    resetShadow,
    clickShadow,
    clickShadowUp
} = useNavigationShadow(navigationRef, props.type === 'mobile')

const navItems = computed(() => {
    if (props.role === 'student') return studentPrimaryLinks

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
                icon: 'restorative'
            }
        ]

        return items
    } else {
        return [
            {
                text: 'Кабинет',
                to: '/parent-home',
                icon: 'calendar'
            },
            {
                text: 'Успеваемость',
                to: '/progress',
                icon: 'module'
            },
            {
                text: 'ДЗ',
                to: '/homework-parent',
                icon: 'homework',
                iconMobile: 'homework'
            }
        ]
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
        ref="navigationRef"
        class="nav__links f relative u__s"
        @mouseleave="resetShadow"
    >
        <div
            v-for="item in navItems"
            :key="item.to"
            class="nav__link nav__link__a__pc f faic fjcc relative"
            @mouseup="clickShadowUp"
            @mousedown="clickShadow"
            @mouseenter="updateShadow"
        >
            <RouterLink
                :to="item.to"
                :aria-label="item.text"
                class="nav__link__a f faic fjcc h-100 w-100"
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
            <span class="nav-tooltip" aria-hidden="true">{{ item.text }}</span>
        </div>
        <span
            class="nav__shadow"
            :class="{
                'nav__shadow--hidden': !isVisible,
                'nav__shadow--snap': snapPosition,
                'nav__shadow--preview': isPreview,
                'nav__shadow--pressed': isPressed
            }"
            :style="{ '--nav-shadow-offset': offset, width: size }"
            aria-hidden="true"
        />
    </div>

    <div v-if="type === 'mobile' && !isFullscreen" class="nav__mobile f faic u__s">
        <div ref="navigationRef" class="nav__mobile__links f fdc faic fjcc relative" @mouseleave="resetShadow">
            <div
                v-for="item in navItems"
                :key="item.to"
                class="nav__link nav__link__a__mob f faic fjcc"
                @mouseenter="updateShadow"
                @mousedown="clickShadow"
                @mouseup="clickShadowUp"
            >
                <RouterLink
                    :to="item.to"
                    :aria-label="item.text"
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
                <span class="nav-tooltip nav-tooltip--side" aria-hidden="true">{{ item.text }}</span>
            </div>
            <span
                class="nav__shadow__mobile"
                :class="{
                    'nav__shadow--hidden': !isVisible,
                    'nav__shadow--snap': snapPosition,
                    'nav__shadow--preview': isPreview,
                    'nav__shadow--pressed': isPressed
                }"
                :style="{ '--nav-shadow-offset': offset, height: size }"
                aria-hidden="true"
            />
        </div>
    </div>
    <nav
        v-if="type === 'mobile' && !isFullscreen"
        class="phone-nav"
        aria-label="Основная навигация"
    >
        <RouterLink v-for="item in navItems" :key="item.to" :to="item.to" :aria-label="item.text" :title="item.text" class="phone-nav-link">
            <div class="nav-icon-wrap">
                <AppIcon :name="item.icon" size="28" />
                <span v-if="item.to === '/chat' && unreadChatsCount" class="nav-chat-badge">
                    {{ unreadChatsCount }}
                </span>
            </div>
        </RouterLink>
    </nav>
</template>
<style scoped>
.nav-tooltip {
    position: absolute;
    top: calc(100% + var(--gap-6));
    left: 50%;
    transform: translateX(-50%);
    z-index: 1100;
    width: max-content;
    max-width: 240px;
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--border-control), var(--shadow-outline-surface);
    color: var(--interactive-color);
    font-size: var(--font-size-14);
    line-height: 1.2;
    text-align: center;
    pointer-events: none;
    opacity: 0;
    transition: opacity var(--motion-duration-instant) var(--motion-ease-out);
}

.nav-tooltip--side {
    top: 50%;
    left: calc(100% + var(--gap-6));
    transform: translateY(-50%);
}

@media (hover: hover) and (pointer: fine) {
    .nav__link:hover .nav-tooltip {
        opacity: 1;
    }
}

.nav__link:has(.nav__link__a:focus-visible) .nav-tooltip {
    opacity: 1;
}

.phone-nav {
    display: none;
}

@media (max-width: 768px) {
    .phone-nav {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        flex: 0 0 auto;
        gap: var(--gap-4);
        margin: var(--padding-6) var(--padding-6) 0;
        padding: var(--padding-4);
        border-radius: var(--ui-radius);
        background: var(--surface-primary);
    }

    .phone-nav-link {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 48px;
        color: var(--interactive-color);
        border-radius: var(--ui-radius);
    }

    .phone-nav-link.router-link-exact-active {
        background: var(--surface-selected);
        font-weight: 600;
    }
}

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
    border-radius: var(--ui-radius);
    background: var(--red-bridge);
    color: var(--white);
    font-size: var(--font-size-10);
    font-weight: 700;
    line-height: 1;
    box-shadow: 0 0 8px var(--red-bridge-mutted-35);
}
</style>
