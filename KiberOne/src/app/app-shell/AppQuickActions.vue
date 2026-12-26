<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { useQuickActionsStore } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { useContentFullscreen } from '@/shared/lib/composables/useContentFullscreen.js'
import { getMotionScrollBehavior } from '@/shared/lib/motion.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'

const route = useRoute()
const router = useRouter()
const modalStore = useModalStore()
const menuStore = useContextMenuStore()
const quickActions = useQuickActionsStore()
const { active: fullscreenActive, toggle: toggleFullscreen } = useContentFullscreen()

const props = defineProps({
    inShell: Boolean,
    staff: Boolean,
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
const isOnLoginPage = computed(() => hiddenPages.includes(route.path))
const isCalendarPage = computed(() => route.path === '/home')
const shouldMount = computed(() => !isOnLoginPage.value && !props.loading)
const shouldShow = computed(() => shouldMount.value && !modalStore.isMobileHeadMenuOpen)

const isMobile = ref(false)
let mobileQuery = null
const syncMobile = () => { isMobile.value = Boolean(mobileQuery?.matches) }

const toggleNavigation = () => {
    if (modalStore.isFullScreen) modalStore.closeFullscreen()
    modalStore.closeSetting('isMenuOpenLeft')
    modalStore.toggleSetting(isMobile.value ? 'isMobileHeadMenuOpen' : 'isMenuOpenRight')
}

const showScrollTop = ref(false)
const SCROLLABLE_SELECTOR =
    '.scroll__dropdown, .app-data-table, .attendance__page, .max__height__scroll, .scrollbar'
let lastScrolledContainer = null
let scrollFrame = null
let pendingScrollTarget = null

const IGNORED_SCROLL_CONTAINERS =
    '.dropdown__menu, .app-dropdown, .app-select-dropdown, .left__menu, .right__menu'

const getScrolledContainer = (target) => {
    if (!(target instanceof Element)) return null
    if (target === document.documentElement || target === document.body) return null
    if (target.closest(IGNORED_SCROLL_CONTAINERS)) return null
    return target.closest(SCROLLABLE_SELECTOR)
}

const isVisibleScrollContainer = (element) => {
    if (!element || !element.isConnected) return false
    if (element.closest(IGNORED_SCROLL_CONTAINERS)) return false
    if (element.scrollTop <= 300) return false
    if (element.getClientRects().length === 0) return false

    const rect = element.getBoundingClientRect()
    if (rect.width <= 0 || rect.height <= 0) return false
    if (
        rect.bottom <= 0 ||
        rect.right <= 0 ||
        rect.top >= window.innerHeight ||
        rect.left >= window.innerWidth
    ) {
        return false
    }

    const style = window.getComputedStyle(element)
    if (style.display === 'none' || style.visibility === 'hidden') return false
    return style.overflowY === 'auto' || style.overflowY === 'scroll' || style.overflowY === 'overlay'
}

const updateScrollState = (scrollTarget) => {
    if (scrollTarget && scrollTarget === lastScrolledContainer &&
        lastScrolledContainer.isConnected && lastScrolledContainer.scrollTop > 300) return
    let scrolled = window.scrollY > 300
    let activeContainer = null

    if (!scrolled) {
        const candidates = []
        const targetContainer = getScrolledContainer(scrollTarget)
        if (targetContainer) candidates.push(targetContainer)
        if (lastScrolledContainer?.isConnected) candidates.push(lastScrolledContainer)
        if (scrollTarget === undefined) {
            for (const element of document.querySelectorAll(SCROLLABLE_SELECTOR)) {
                candidates.push(element)
            }
        }
        for (const element of candidates) {
            if (isVisibleScrollContainer(element)) {
                scrolled = true
                activeContainer = element
                break
            }
        }
    }

    lastScrolledContainer = scrolled ? activeContainer : null
    showScrollTop.value = scrolled
}

const checkScroll = (event) => {
    pendingScrollTarget = event?.target ?? null
    if (scrollFrame !== null) return
    if (typeof requestAnimationFrame !== 'function') {
        updateScrollState(pendingScrollTarget ?? undefined)
        return
    }
    scrollFrame = requestAnimationFrame(() => {
        scrollFrame = null
        const target = pendingScrollTarget
        pendingScrollTarget = null
        updateScrollState(target ?? undefined)
    })
}

const scrollToTop = () => {
    window.scrollTo({ top: 0, behavior: getMotionScrollBehavior() })
    const targets = new Set()
    if (lastScrolledContainer?.isConnected && lastScrolledContainer.scrollTop > 0) {
        targets.add(lastScrolledContainer)
    }
    document
        .querySelectorAll(
            '.scroll__dropdown, .app-data-table, .attendance__page, .max__height__scroll, .settings-tab-content, .settings-master-scroll, .settings-content-wrapper'
        )
        .forEach((el) => {
            if (el.scrollTop > 0) targets.add(el)
        })
    targets.forEach((el) => {
        el.scrollTo({ top: 0, behavior: getMotionScrollBehavior() })
    })
}

watch(
    () => route.fullPath,
    () => {
        if (menuOpen.value) menuStore.hideMenu()
        lastScrolledContainer = null
        showScrollTop.value = false
        updateScrollState()
    }
)

const buildMenuItems = () => {
    const items = quickActions.sortedActions.map(action => ({
        label: action.label,
        icon: action.icon,
        danger: Boolean(action.danger),
        hidden: Boolean(action.hidden),
        children: action.children,
        action: () => action.action?.()
    }))
    if (showScrollTop.value && !isCalendarPage.value) {
        items.push({ label: 'Наверх', icon: 'arrow-down', action: scrollToTop })
    }
    if (route.meta.contentFullscreen) {
        items.push({
            label: fullscreenActive.value ? 'Выйти из полного экрана' : 'На полный экран',
            icon: fullscreenActive.value ? 'fullscreen-off' : 'fullscreen-on',
            action: toggleFullscreen
        })
    }
    if (props.staff && route.name !== 'search') {
        items.push({ label: 'Поиск', icon: 'search', action: () => router.push({ name: 'search' }) })
    }
    const navigationOpen = isMobile.value ? modalStore.isMobileHeadMenuOpen : modalStore.isMenuOpenRight
    items.push({
        label: navigationOpen ? 'Закрыть меню' : 'Открыть меню',
        icon: navigationOpen ? 'menu-close' : 'menu-dots',
        action: toggleNavigation
    })
    return items.filter(item => !item.hidden)
}

const menuOpen = computed(() => menuStore.isVisible && menuStore.trigger?.id === 'page-actions-toggle')

const toggleMenu = event => {
    const rect = event.currentTarget.getBoundingClientRect()
    menuStore.showMenu({
        type: event.type,
        currentTarget: event.currentTarget,
        clientX: rect.right,
        clientY: rect.top - 8,
        above: true
    }, buildMenuItems(), null)
}

watch(shouldShow, visible => {
    if (!visible && menuOpen.value) menuStore.hideMenu()
})

onMounted(() => {
    window.addEventListener('scroll', checkScroll, true)
    updateScrollState()
    if (typeof window.matchMedia === 'function') {
        mobileQuery = window.matchMedia('(max-width: 768px)')
        syncMobile()
        mobileQuery.addEventListener('change', syncMobile)
    }
})

onUnmounted(() => {
    if (menuOpen.value) menuStore.hideMenu()
    window.removeEventListener('scroll', checkScroll, true)
    mobileQuery?.removeEventListener('change', syncMobile)
    if (scrollFrame !== null && typeof cancelAnimationFrame === 'function') {
        cancelAnimationFrame(scrollFrame)
        scrollFrame = null
    }
})
</script>

<template>
    <Teleport to="body" :disabled="inShell">
        <transition name="k-fade" appear>
            <div
                id="app-quick-actions"
                v-if="shouldMount"
                v-show="shouldShow"
                class="app-quick-actions"
                :class="{
                    'app-quick-actions--inline': inShell
                }"
            >
                <AppButton
                    id="page-actions-toggle"
                    aria-haspopup="menu"
                    :aria-expanded="menuOpen"
                    variant="unstyled"
                    icon-only
                    class="quick-actions-btn f faic fjcc pointer u__s"
                    aria-label="Действия"
                    hint-u="Действия"
                    :icon="menuOpen ? 'menu-close' : 'menu-dots'"
                    :icon-size="24"
                    @click.stop="toggleMenu"
                />
            </div>
        </transition>
    </Teleport>
</template>

<style>
:root {
    /* Кнопка действий одного размера с кнопками рельса правого меню:
       --control-height-medium зависит от --ui-radius, поэтому форма меняется
       вместе с закруглением, а размер и позиция остаются стабильными. */
    --quick-action-size: var(--control-height-medium);
}

body {
    --quick-actions-bottom: calc(var(--shell-inset) * 2);
}

.app-quick-actions {
    position: fixed;
    bottom: var(--quick-actions-bottom);
    right: calc(var(--shell-inset) + var(--padding-12));
    z-index: var(--z-quick-actions);
    pointer-events: none;
}

@media (min-width: 769px) {
    .app-quick-actions--inline {
        position: relative;
        flex: 0 0 0;
        align-self: stretch;
        min-width: 0;
        bottom: auto;
        right: auto;
    }

    .app-quick-actions--inline .quick-actions-btn {
        position: absolute;
        bottom: var(--shell-inset);
        right: var(--padding-12);
    }
}

.app-quick-actions .quick-actions-btn {
    box-sizing: border-box;
    cursor: pointer;
    display: grid;
    place-items: center;
    width: var(--quick-action-size);
    height: var(--quick-action-size);
    padding: 0;
    border: none;
    border-radius: var(--ui-radius);
    background: var(--main-color);
    color: var(--text-on-accent);
    box-shadow: 0 0 8px 0 var(--black-mutted-4);
    pointer-events: auto;
    transition:
        transform var(--app-transition-speed) var(--motion-ease-material),
        background-color var(--motion-duration-standard) var(--motion-ease-standard);
}

.app-quick-actions .quick-actions-btn > svg {
    width: 24px;
    height: 24px;
    flex: 0 0 24px;
}

.app-quick-actions .quick-actions-btn[aria-expanded='true'] {
    background: var(--interactive-color);
}

.app-quick-actions .quick-actions-btn:active {
    transform: scale(0.96);
}

body:has(#app-quick-actions) {
    --page-actions-clearance: calc(
        var(--quick-action-size) + var(--quick-actions-bottom) + var(--gap-6)
    );
}

@media (max-width: 768px) {
    body {
        --quick-actions-bottom: var(--mobile-action-bottom);
    }

    .app-quick-actions {
        right: var(--mobile-action-inset);
    }

    .app-quick-actions .quick-actions-btn {
        border-radius: 100%;
    }
}
</style>