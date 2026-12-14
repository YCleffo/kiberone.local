<script setup>
import { ref, onMounted, onUnmounted, computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useFullscreen } from '@/shared/lib/composables/useFullscreen.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const route = useRoute()
const modalStore = useModalStore()
const { toggleFullscreen } = useFullscreen()

const props = defineProps({
    loading: {
        type: Boolean,
        default: false
    }
})

const hiddenPages = [
    '/login',
    '/restore-password',
    '/force-password-change',
    '/parent/register',
    '/parent/pending'
]
const isOnLoginPage = computed(
    () =>
        hiddenPages.includes(route.path) ||
        route.path === '/chat' ||
        route.path.startsWith('/chat/')
)
const isCalendarPage = computed(() => route.path === '/home')
const shouldMount = computed(() => !isOnLoginPage.value && !props.loading)
const isAnyMenuOpen = computed(
    () => modalStore.isMenuOpenRight || modalStore.isMenuOpenLeft || modalStore.isMobileHeadMenuOpen
)
const shouldShow = computed(() => shouldMount.value && !isAnyMenuOpen.value)

const toggleVideoFullscreen = () => {
    toggleFullscreen(document.documentElement)
}

const fullscreenLabel = computed(() =>
    modalStore.isFullScreen ? 'Выйти из полного экрана' : 'На полный экран'
)

const showScrollTop = ref(false)

const checkScroll = (e) => {
    let scrolled = window.scrollY > 300
    if (!scrolled && e && e.target && e.target.scrollTop > 300) {
        if (e.target instanceof Element && !e.target.closest('.dropdown__menu, .app-dropdown')) {
            scrolled = true
        }
    }

    if (!scrolled) {
        const containers = document.querySelectorAll(
            '.scroll__dropdown, .table__stock, .attendance__page, .max__height__scroll'
        )
        for (let el of containers) {
            if (el.scrollTop > 300) {
                scrolled = true
                break
            }
        }
    }
    showScrollTop.value = scrolled
}

const scrollToTop = () => {
    window.scrollTo({ top: 0, behavior: 'smooth' })
    const containers = document.querySelectorAll(
        '.scroll__dropdown, .table__stock, .attendance__page, .max__height__scroll'
    )
    containers.forEach((el) => {
        el.scrollTo({ top: 0, behavior: 'smooth' })
    })
}

const isVisible = ref(true)
let hideTimeout = null
let isHovered = false
let isPinned = false

const FLOATING_ACTIONS_ACTIVITY_EVENT = 'app-floating-actions:activity'
const FLOATING_ACTIONS_VISIBILITY_EVENT = 'app-floating-actions:visibility'
const DEFAULT_HIDE_DELAY = 10000

const emitFloatingActionsVisibility = (visible) => {
    if (typeof window === 'undefined') return
    window.dispatchEvent(
        new CustomEvent(FLOATING_ACTIONS_VISIBILITY_EVENT, {
            detail: { visible }
        })
    )
}

const resetHideTimeout = (hideDelay = DEFAULT_HIDE_DELAY) => {
    if (hideTimeout) clearTimeout(hideTimeout)

    if (!isVisible.value) {
        isVisible.value = true
    }

    if (isHovered || isPinned) return

    hideTimeout = setTimeout(() => {
        isVisible.value = false
    }, hideDelay)
}

const handleMouseEnter = () => {
    isHovered = true
    if (!isVisible.value) isVisible.value = true
    if (hideTimeout) clearTimeout(hideTimeout)
}

const handleMouseLeave = () => {
    isHovered = false
    if (!isPinned) resetHideTimeout()
}

const onGlobalActivity = () => {
    if (!isPinned) resetHideTimeout()
}

const onFloatingActionsPin = (event) => {
    isPinned = !!event?.detail?.pinned
    if (isPinned) {
        if (hideTimeout) clearTimeout(hideTimeout)
        isVisible.value = true
    } else {
        resetHideTimeout()
    }
}

const onFloatingActionsActivity = (event) => {
    const hideDelay = Number(event?.detail?.hideDelay || DEFAULT_HIDE_DELAY)
    if (!isPinned) resetHideTimeout(Number.isFinite(hideDelay) ? hideDelay : DEFAULT_HIDE_DELAY)
}

watch(
    () => shouldShow.value && isVisible.value,
    (visible) => emitFloatingActionsVisibility(visible)
)

onMounted(() => {
    resetHideTimeout()
    window.addEventListener('mousemove', onGlobalActivity)
    window.addEventListener('touchstart', onGlobalActivity)
    window.addEventListener('pointerdown', onGlobalActivity)
    window.addEventListener('keydown', onGlobalActivity)
    window.addEventListener('app-floating-actions:pin', onFloatingActionsPin)
    window.addEventListener(FLOATING_ACTIONS_ACTIVITY_EVENT, onFloatingActionsActivity)
    window.addEventListener('scroll', checkScroll, true)
    checkScroll()
})

onUnmounted(() => {
    if (hideTimeout) clearTimeout(hideTimeout)
    window.removeEventListener('mousemove', onGlobalActivity)
    window.removeEventListener('touchstart', onGlobalActivity)
    window.removeEventListener('pointerdown', onGlobalActivity)
    window.removeEventListener('keydown', onGlobalActivity)
    window.removeEventListener('app-floating-actions:pin', onFloatingActionsPin)
    window.removeEventListener(FLOATING_ACTIONS_ACTIVITY_EVENT, onFloatingActionsActivity)
    window.removeEventListener('scroll', checkScroll, true)
})
</script>

<template>
    <Teleport to="body">
        <transition name="floating-fade">
            <div id="app-floating-actions" v-if="shouldMount" v-show="shouldShow && isVisible"
                class="app-floating-actions" @mouseenter="handleMouseEnter" @mouseleave="handleMouseLeave">
                <AppButton class="floating-action-btn fullscreen-btn" @click="toggleVideoFullscreen"
                    :aria-label="fullscreenLabel" :hint-u="fullscreenLabel">
                    <AppIcon name="fullscreen-frame" size="24" color="var(--white)" />
                    <div class="fullscreen-cursors">
                        <AppIcon v-if="modalStore.isFullScreen === false" name="fullscreen-cursors-on" size="24"
                            color="var(--white)" />
                        <AppIcon v-if="modalStore.isFullScreen === true" name="fullscreen-cursors-off" size="24"
                            color="var(--white)" />
                    </div>
                </AppButton>

                <transition name="scroll-btn-pop">
                    <AppButton v-if="showScrollTop && !isCalendarPage" class="floating-action-btn scroll-top-btn"
                        @click="scrollToTop" aria-label="Наверх" hint-u="Наверх">
                        <AppIcon name="arrow-down" size="24" color="var(--white)" style="transform: rotate(180deg)" />
                    </AppButton>
                </transition>
            </div>
        </transition>
    </Teleport>
</template>
<style>
.app-floating-actions {
    position: fixed;
    bottom: 32px;
    right: 32px;
    z-index: 9999;
    pointer-events: none;
    display: flex;
    flex-direction: row-reverse;
    flex-wrap: wrap-reverse;
    gap: var(--gap-12);
    align-items: center;
    justify-content: flex-end;
    max-width: min(520px, 90vw);
}

.app-floating-actions .floating-action-btn {
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    min-width: 44px;
    height: 44px;
    flex: 0 0 44px;
    border-radius: var(--border-radius-30);
    background: var(--main-color);
    box-shadow: 0 0 8px 0 var(--black-mutted-4);
    position: relative;
    pointer-events: auto;
    opacity: 1;
    transform: scale(1) translateY(0);
    transition:
        transform var(--app-transition-speed) var(--motion-ease-material),
        background-color var(--motion-duration-standard) var(--motion-ease-standard),
        opacity var(--app-transition-speed) var(--motion-ease-standard);
}

.app-floating-actions .btn__pin__right {
    position: relative !important;
    right: auto !important;
    bottom: auto !important;
    z-index: auto !important;
    width: 44px !important;
    min-width: 44px !important;
    max-width: 44px !important;
    height: 44px !important;
    padding: 0 !important;
    pointer-events: auto;
    border-radius: var(--border-radius-30);
    box-shadow: 0 0 8px 0 var(--black-mutted-4);
}

.app-floating-actions .btn__pin__right>span {
    display: none;
}

.app-floating-actions .btn__pin__right>svg {
    width: 24px;
    height: 24px;
    flex: 0 0 24px;
}

.app-floating-actions .module-opener-floating,
.app-floating-actions .absolute-module-control {
    pointer-events: auto;
}

.app-floating-actions .floating-action-btn:nth-last-child(1) {
    z-index: 10;
}

.app-floating-actions .floating-action-btn:nth-last-child(2) {
    z-index: 11;
}

.app-floating-actions .floating-action-btn:nth-last-child(3) {
    z-index: 12;
}

.app-floating-actions .floating-action-btn:nth-last-child(4) {
    z-index: 13;
}

.app-floating-actions .floating-action-btn:nth-last-child(5) {
    z-index: 14;
}

.app-floating-actions .floating-action-btn:hover,
.app-floating-actions .floating-action-btn:active {
    transition-delay: var(--motion-delay-none) !important;
}

.app-floating-actions .fullscreen-cursors {
    position: absolute;
}

.scroll-btn-pop-enter-active {
    animation: scrollBtnPopIn var(--app-transition-speed) var(--motion-ease-back-out) forwards;
}

.scroll-btn-pop-leave-active {
    animation: scrollBtnPopOut var(--motion-duration-standard) var(--motion-ease-accelerate) forwards;
}

@keyframes scrollBtnPopIn {
    0% {
        opacity: 0;
        transform: scale(0.4) translateY(12px);
    }

    100% {
        opacity: 1;
        transform: scale(1) translateY(0);
    }
}

@keyframes scrollBtnPopOut {
    0% {
        opacity: 1;
        transform: scale(1) translateY(0);
    }

    100% {
        opacity: 0;
        transform: scale(0.4) translateY(12px);
    }
}

@media all and (max-width: 1440px) {
    .app-floating-actions {
        bottom: 24px;
        right: 24px;
    }
}

@media all and (max-width: 1040px) {
    .app-floating-actions {
        bottom: var(--safe-area-inset-bottom);
        left: 12px;
        right: 12px;
        max-width: 94vw;
        justify-content: flex-end;
        align-content: flex-end;
        gap: var(--gap-6);
    }

    .app-floating-actions .floating-action-btn,
    .app-floating-actions .btn__pin__right {
        flex: 0 0 44px;
        width: 44px !important;
        min-width: 44px !important;
        max-width: 44px !important;
        height: 44px !important;
    }

    .app-floating-actions .module-opener-floating {
        display: flex;
        flex: 0 0 auto;
    }
}
</style>