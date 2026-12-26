<script setup>
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useNavigationShadow } from '@/shared/lib/composables/useNavigationShadow.js'
import { primaryLinks } from './studentNavigation.js'

const props = defineProps({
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
} = useNavigationShadow(navigationRef)

const navItems = computed(() => primaryLinks(props.role, absentCount.value))

const navigateTo = (to, event) => {
    event?.preventDefault?.()
    void router.push(to)
}

defineEmits(['open-top-menu'])
</script>

<template>
    <div
        v-if="!isFullscreen"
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
                :aria-label="item.count ? `${item.text} — ${item.count}` : item.text"
                :hint-u="item.count ? `${item.text} — ${item.count}` : item.text"
                class="nav__link__a f faic fjcc h-100 w-100"
                @click="navigateTo(item.to, $event)"
            >
                <div class="nav-icon-wrap if">
                    <AppIcon :name="item.icon" size="36" stroke-width="1" />
                    <span
                        v-if="item.to === '/chat' && unreadChatsCount > 0"
                        class="nav-chat-badge f faic fjcc"
                    >
                        {{ unreadChatsCount }}
                    </span>
                </div>
            </RouterLink>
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
</template>
<style scoped>
.nav-icon-wrap {
    position: relative;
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
    font-size: var(--font-size-12);
    font-weight: 700;
    line-height: 1;
    box-shadow: 0 0 8px var(--red-bridge-mutted-35);
}
</style>
