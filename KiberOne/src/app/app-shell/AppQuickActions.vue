<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { useQuickActionsStore } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { useContentFullscreen } from '@/shared/lib/composables/useContentFullscreen.js'
import { getMotionScrollBehavior } from '@/shared/lib/motion.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'

const route = useRoute()
const modalStore = useModalStore()
const menuStore = useContextMenuStore()
const quickActions = useQuickActionsStore()
const { active: fullscreenActive, toggle: toggleFullscreen } = useContentFullscreen()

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
const isOnLoginPage = computed(() => hiddenPages.includes(route.path))
const isCalendarPage = computed(() => route.path === '/home')
const shouldMount = computed(() => !isOnLoginPage.value && !props.loading)
const isShellMenuOpen = computed(() =>
    Boolean(modalStore.isMenuOpenRight || modalStore.isMenuOpenLeft || modalStore.isMobileHeadMenuOpen)
)
const shouldShow = computed(() => shouldMount.value && !isShellMenuOpen.value)

const isMobile = ref(false)
let mobileQuery = null
const syncMobile = () => { isMobile.value = Boolean(mobileQuery?.matches) }

const toggleMobileMenu = () => {
    modalStore.toggleSetting('isMobileHeadMenuOpen')
    modalStore.closeSetting('isMenuOpenRight')
    modalStore.closeSetting('isMenuOpenLeft')
}

const showScrollTop = ref(false)
const SCROLLABLE_SELECTOR =
    '.scroll__dropdown, .app-data-table, .attendance__page, .max__height__scroll, .scrollbar'
let lastScrolledContainer = null
let scrollFrame = null
let pendingScrollTarget = null

const IGNORED_SCROLL_CONTAINERS =
    '.dropdown__menu, .app-dropdown, .app-select-dropdown, .nav__mobile__head, .left__menu, .right__menu'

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
        lastScrolledContainer = null
        showScrollTop.value = false
        updateScrollState()
        syncBottomAlign()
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
    if (isMobile.value) {
        items.push({
            label: modalStore.isMobileHeadMenuOpen ? 'Закрыть меню' : 'Открыть меню',
            icon: modalStore.isMobileHeadMenuOpen ? 'menu-close' : 'menu-dots',
            action: toggleMobileMenu
        })
    }
    return items.filter(item => !item.hidden)
}

const trigger = ref(null)

// Кнопка действий всегда на одной линии с закреплённой кнопкой «Выход» в правом меню.
let bottomAlignTimer = null
const syncBottomAlign = () => {
    const logout = document.querySelector('.right-menu-footer [aria-label="Выход"]')
    const rootStyle = document.documentElement.style
    if (logout && logout.getClientRects().length) {
        const gap = Math.round(window.innerHeight - logout.getBoundingClientRect().bottom)
        rootStyle.setProperty('--quick-actions-bottom', `${gap}px`)
    } else {
        rootStyle.removeProperty('--quick-actions-bottom')
    }
}

const openMenu = () => {
    const rect = trigger.value?.getBoundingClientRect()
    if (!rect) return
    menuStore.showMenu(
        {
            clientX: rect.right,
            clientY: rect.top,
            preventDefault: () => {},
            stopPropagation: () => {}
        },
        buildMenuItems(),
        null,
        'Действия'
    )
}

onMounted(() => {
    window.addEventListener('scroll', checkScroll, true)
    window.addEventListener('resize', syncBottomAlign)
    syncBottomAlign()
    bottomAlignTimer = setTimeout(syncBottomAlign, 300)
    updateScrollState()
    if (typeof window.matchMedia === 'function') {
        mobileQuery = window.matchMedia('(max-width: 768px)')
        syncMobile()
        mobileQuery.addEventListener('change', syncMobile)
    }
})

onUnmounted(() => {
    window.removeEventListener('scroll', checkScroll, true)
    window.removeEventListener('resize', syncBottomAlign)
    if (bottomAlignTimer !== null) clearTimeout(bottomAlignTimer)
    mobileQuery?.removeEventListener('change', syncMobile)
    if (scrollFrame !== null && typeof cancelAnimationFrame === 'function') {
        cancelAnimationFrame(scrollFrame)
        scrollFrame = null
    }
})
</script>

<template>
    <Teleport to="body">
        <transition name="k-rise" appear>
            <div
                id="app-quick-actions"
                v-if="shouldMount"
                v-show="shouldShow"
                class="app-quick-actions"
                :class="{
                    'app-quick-actions--menu-open': modalStore.isMobileHeadMenuOpen
                }"
            >
                <AppButton
                    ref="trigger"
                    variant="unstyled"
                    icon-only
                    class="quick-actions-btn f faic fjcc pointer u__s"
                    aria-label="Действия"
                    hint-u="Действия"
                    icon="menu-dots"
                    :icon-size="24"
                    @click.stop="openMenu"
                />
                <div id="app-floating-pagination" class="app-floating-pagination f faic fjcc"></div>
            </div>
        </transition>
    </Teleport>
</template>

<style>
:root {
    --quick-action-size: 48px;
    --quick-actions-bottom: var(--padding-24);
    --floating-pagination-bottom: 32px;
    --floating-pagination-clearance: calc(
        var(--control-height-medium) + var(--padding-24) + var(--padding-24)
    );
}

body:has(.main .app-data-table-track-x[data-scrollable='true']) {
    --floating-table-clearance: var(--scrollbar-size);
}

.app-quick-actions {
    position: fixed;
    bottom: calc(var(--quick-actions-bottom) + var(--floating-table-clearance, 0px));
    right: calc(32px + var(--compact-right-menu-offset));
    z-index: var(--z-quick-actions);
    pointer-events: none;
}

.app-quick-actions .quick-actions-btn {
    box-sizing: border-box;
    cursor: pointer;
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

.app-quick-actions .quick-actions-btn:active {
    transform: scale(0.96);
}

body.app-content-fullscreen .app-quick-actions--menu-open {
    display: none;
}

.app-floating-pagination {
    position: fixed;
    left: calc((100% - var(--compact-right-menu-offset)) / 2);
    bottom: var(--floating-pagination-bottom);
    transform: translateX(-50%);
    z-index: var(--z-floating-pagination);
    max-width: calc(100vw / var(--ui-scale, 1) - 64px - var(--compact-right-menu-offset));
    pointer-events: none;
}

.app-floating-pagination:empty {
    display: none;
}

#app-floating-pagination .pagination-container {
    width: auto;
    max-width: 100%;
    margin-top: 0 !important;
    padding: 0;
    gap: var(--gap-6);
    pointer-events: auto;
}

body:has(#app-quick-actions) {
    --padding-floating-actions: calc(
        var(--quick-action-size) + var(--quick-actions-bottom) +
            var(--gap-6) + var(--floating-table-clearance, 0px)
    );
    --padding-floating-table: var(--padding-floating-actions);
}

body.has-floating-pagination:has(#app-quick-actions) {
    --padding-floating-table: max(
        var(--padding-floating-actions),
        var(--floating-pagination-clearance)
    );
}

@media (max-width: 1440px) {
    :root {
        --quick-actions-bottom: var(--padding-12);
        --floating-pagination-bottom: 24px;
    }

    .app-quick-actions {
        right: calc(24px + var(--compact-right-menu-offset));
    }
}

@media (max-width: 1040px) {
    :root {
        --floating-pagination-bottom: calc(64px + var(--safe-area-inset-bottom));
        --floating-pagination-clearance: calc(
            64px + var(--control-height-medium) + var(--padding-24) +
                var(--safe-area-inset-bottom)
        );
    }

    .app-quick-actions {
        right: calc(14px + var(--compact-right-menu-offset));
    }

    .app-floating-pagination {
        max-width: calc(100vw / var(--ui-scale, 1) - 28px - var(--compact-right-menu-offset));
    }
}

/* На мобильных боковые кнопки (меню слева и действия справа) должны быть
   одинаковыми: один размер, круглая форма и один отступ от края. */
@media (max-width: 768px) {
    .app-quick-actions {
        right: 12px;
    }

    .app-quick-actions .quick-actions-btn {
        border-radius: 100%;
    }
}
</style>