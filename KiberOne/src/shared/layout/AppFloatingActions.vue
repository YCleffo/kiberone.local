<script setup>
import { ref, onMounted, onUnmounted, computed, watch, nextTick } from 'vue'
import { useRoute } from 'vue-router'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const route = useRoute()
const modalStore = useModalStore()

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
const toggleMobileMenu = () => {
    modalStore.toggleSetting('isMobileHeadMenuOpen')
    modalStore.closeSetting('isMenuOpenRight')
    modalStore.closeSetting('isMenuOpenLeft')
    modalStore.closeSetting('isDatepickerOpen')
    modalStore.closeSetting('iscloseDatepicker')
}
const shouldShow = computed(() => shouldMount.value)

const floatingTooltipRef = ref(null)
const floatingTooltip = ref({ visible: false, text: '', x: 0, y: 0 })
let activeTooltipTarget = null

const hideFloatingTooltip = () => {
    activeTooltipTarget = null
    floatingTooltip.value.visible = false
}

const showFloatingTooltipFor = async (target) => {
    const el = target instanceof Element ? target.closest('[hint-u], [aria-label], [title]') : null
    if (
        !el ||
        !el.closest('#app-floating-actions') ||
        el.matches(':disabled, [aria-disabled="true"], .disabled, .is-disabled')
    ) {
        hideFloatingTooltip()
        return
    }
    const text = String(
        el.getAttribute('hint-u') || el.getAttribute('aria-label') || el.getAttribute('title') || ''
    ).trim()
    if (!text) {
        hideFloatingTooltip()
        return
    }
    if (
        activeTooltipTarget === el &&
        floatingTooltip.value.visible &&
        floatingTooltip.value.text === text
    ) {
        return
    }
    activeTooltipTarget = el
    floatingTooltip.value = { visible: true, text, x: 0, y: 0 }
    await nextTick()
    if (activeTooltipTarget !== el) return
    const rect = el.getBoundingClientRect()
    const tipWidth = floatingTooltipRef.value?.offsetWidth || 0
    const tipHeight = floatingTooltipRef.value?.offsetHeight || 0
    const margin = 8
    let x = rect.left + rect.width / 2
    x = Math.min(Math.max(x, margin + tipWidth / 2), window.innerWidth - margin - tipWidth / 2)
    let y = rect.top - 8
    if (y - tipHeight < margin) {
        y = margin + tipHeight
    }
    floatingTooltip.value = { visible: true, text, x, y }
}

const handleFloatingTooltipOver = (event) => {
    void showFloatingTooltipFor(event.target)
}

const handleFloatingTooltipOut = (event) => {
    if (!activeTooltipTarget) return
    if (event.relatedTarget && activeTooltipTarget.contains(event.relatedTarget)) return
    hideFloatingTooltip()
}

const showScrollTop = ref(false)
const SCROLLABLE_SELECTOR =
    '.scroll__dropdown, .table__stock, .attendance__page, .max__height__scroll, .scrollbar'
let lastScrolledContainer = null
let scrollFrame = null
let pendingScrollTarget = null

const getScrolledContainer = (target) => {
    if (!(target instanceof Element)) return null
    if (target === document.documentElement || target === document.body) return null
    return target.closest(SCROLLABLE_SELECTOR)
}

const updateScrollState = (scrollTarget) => {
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
            if (element.scrollTop > 300 && !element.closest('.dropdown__menu, .app-dropdown')) {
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
    window.scrollTo({ top: 0, behavior: 'smooth' })
    const targets = new Set()
    if (lastScrolledContainer?.isConnected && lastScrolledContainer.scrollTop > 0) {
        targets.add(lastScrolledContainer)
    }
    document
        .querySelectorAll(
            '.scroll__dropdown, .table__stock, .attendance__page, .max__height__scroll, .settings-tab-content, .settings-master-scroll, .settings-content-wrapper'
        )
        .forEach((el) => {
            if (el.scrollTop > 0) targets.add(el)
        })
    targets.forEach((el) => {
        el.scrollTo({ top: 0, behavior: 'smooth' })
    })
}

const FLOATING_ACTIONS_VISIBILITY_EVENT = 'app-floating-actions:visibility'

const emitFloatingActionsVisibility = (visible) => {
    if (typeof window === 'undefined') return
    window.dispatchEvent(
        new CustomEvent(FLOATING_ACTIONS_VISIBILITY_EVENT, {
            detail: { visible }
        })
    )
}

watch(
    () => shouldShow.value,
    (visible) => emitFloatingActionsVisibility(visible),
    { immediate: true }
)

onMounted(() => {
    window.addEventListener('scroll', checkScroll, true)
    updateScrollState()
})

onUnmounted(() => {
    window.removeEventListener('scroll', checkScroll, true)
    if (scrollFrame !== null && typeof cancelAnimationFrame === 'function') {
        cancelAnimationFrame(scrollFrame)
        scrollFrame = null
    }
})
</script>

<template>
    <Teleport to="body">
        <transition name="floating-fade">
            <div
                id="app-floating-actions"
                v-if="shouldMount"
                v-show="shouldShow"
                class="app-floating-actions"
                @mouseover="handleFloatingTooltipOver"
                @mouseout="handleFloatingTooltipOut"
                @focusin="handleFloatingTooltipOver"
                @focusout="handleFloatingTooltipOut"
            >
                <transition name="scroll-btn-pop">
                    <AppButton
                        v-if="showScrollTop && !isCalendarPage"
                        class="floating-action-btn scroll-top-btn"
                        @click="scrollToTop"
                        aria-label="Наверх"
                        hint-u="Наверх"
                    >
                        <AppIcon
                            name="arrow-down"
                            size="24"
                            color="var(--white)"
                            style="transform: rotate(180deg)"
                        />
                    </AppButton>
                </transition>
                <AppButton
                    class="floating-action-btn menu-toggle-btn f faic fjcc pointer"
                    :aria-label="modalStore.isMobileHeadMenuOpen ? 'Закрыть меню' : 'Открыть меню'"
                    :hint-u="modalStore.isMobileHeadMenuOpen ? 'Закрыть меню' : 'Открыть меню'"
                    @click="toggleMobileMenu"
                >
                    <AppIcon
                        :name="modalStore.isMobileHeadMenuOpen ? 'menu-close' : 'menu-dots'"
                        size="24"
                        color="var(--white)"
                    />
                </AppButton>
                <div
                    v-show="floatingTooltip.visible"
                    ref="floatingTooltipRef"
                    class="app-floating-tooltip"
                    :style="{ left: `${floatingTooltip.x}px`, top: `${floatingTooltip.y}px` }"
                    role="tooltip"
                >
                    {{ floatingTooltip.text }}
                </div>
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
    flex-wrap: nowrap;
    gap: var(--gap-12);
    align-items: center;
    justify-content: flex-end;
    max-width: calc(100vw - 64px);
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

.app-floating-actions .btn__pin__right > span {
    display: none;
}

.app-floating-actions .btn__pin__right > svg {
    width: 24px;
    height: 24px;
    flex: 0 0 24px;
}

.app-floating-actions .module-opener-floating,
.app-floating-actions .absolute-module-control {
    pointer-events: auto;
}

.app-floating-tooltip {
    position: fixed;
    transform: translate(-50%, -100%);
    z-index: 100000;
    padding: var(--padding-4) var(--padding-10);
    border-radius: var(--border-radius-12);
    background: var(--surface-primary);
    color: var(--blue__white);
    box-shadow:
        0 0 0 1px var(--main-color),
        0 2px 8px 0 var(--black-mutted-4);
    font-size: var(--font-size-12);
    line-height: 1.2;
    white-space: nowrap;
    pointer-events: none;
}

.app-floating-actions .floating-action-btn--success {
    background: var(--green);
}

.app-floating-actions .floating-action-btn--danger {
    background: var(--red);
}

.app-floating-actions .menu-toggle-btn {
    display: none;
    order: 9999;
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
    animation: scrollBtnPopOut var(--motion-duration-standard) var(--motion-ease-accelerate)
        forwards;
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

@media (max-width: 1440px) {
    .app-floating-actions {
        bottom: 24px;
        right: 24px;
    }
}

@media (max-width: 768px) {
    .app-floating-actions .menu-toggle-btn {
        display: flex !important;
    }
}

@media (max-width: 1040px) {
    .app-floating-actions .fullscreen-btn {
        display: none !important;
    }

    .app-floating-actions {
        bottom: calc(var(--safe-area-inset-bottom) + 12px);
        left: 12px;
        right: 12px;
        max-width: 94vw;
        flex-wrap: wrap-reverse;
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

@media (min-width: 769px) and (max-width: 1240px) {
    .app-floating-actions {
        left: calc(12px + var(--nav-link-mobile-width, 44px));
    }
}

.app-floating-actions .floating-bulk-controls {
    pointer-events: auto;
    flex-wrap: nowrap;
    max-width: min(620px, calc(100vw - 160px));
}

.app-floating-actions .floating-bulk-select {
    width: 220px;
    min-width: 180px;
}

.app-floating-actions .floating-bulk-select .select-header {
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    color: var(--text-primary);
    height: 44px;
    min-height: 44px;
    padding: 0 16px;
}

.app-floating-actions .floating-bulk-apply {
    width: auto !important;
    min-width: 112px;
    height: 44px !important;
    padding: 0 16px !important;
    border-radius: var(--border-radius-30) !important;
    pointer-events: auto;
}

@media (min-width: 1041px) {
    .app-floating-actions .floating-select-all--mobile {
        display: none !important;
    }
}

@media (max-width: 768px) {
    .app-floating-actions .floating-bulk-controls {
        position: fixed;
        left: 12px;
        right: 12px;
        bottom: 74px;
        max-width: none;
        flex-wrap: wrap;
        justify-content: flex-end;
        pointer-events: none;
    }

    .app-floating-actions .floating-bulk-controls > * {
        pointer-events: auto;
    }

    .app-floating-actions .floating-bulk-select {
        flex: 1 1 160px;
        width: auto;
        min-width: 0;
    }

    .app-floating-actions .floating-bulk-select .select-header {
        height: 40px;
        min-height: 40px;
        padding: 0 12px;
        font-size: 13px;
    }

    .app-floating-actions .floating-bulk-apply {
        min-width: 0;
        height: 40px !important;
        font-size: 13px;
    }
}

.app-floating-actions .scroll-top-btn {
    position: fixed !important;
    left: 32px !important;
    right: auto !important;
    bottom: 32px !important;
    z-index: 30;
}

@media (min-width: 769px) and (max-width: 1240px) {
    .app-floating-actions .scroll-top-btn {
        left: calc(var(--nav-link-mobile-width, 44px) + 24px) !important;
    }
}

@media (max-width: 768px) {
    .app-floating-actions .scroll-top-btn {
        left: 16px !important;
        bottom: 20px !important;
    }
}
</style>
