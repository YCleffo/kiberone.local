<script setup>
import { nextTick, onMounted, onUnmounted, ref } from 'vue'
import { getAdaptivePointerColor } from '@/shared/lib/utils/adaptivePointerColor.js'
import { getUiScale } from '@/shared/lib/uiScale.js'
const cursor = ref(null)
const cursor_2 = ref(null)
const hintEl = ref(null)
const isHovered = ref(false)
const isHoveredImpo = ref(false)
const isClicked = ref(false)
const isOutOfBounds = ref(false)
const pc__active = ref(false)
const hasMoved = ref(typeof window !== 'undefined' && typeof window.lastMouseX === 'number')
const isTabFocused = ref(typeof document !== 'undefined' ? document.hasFocus() : true)
const hintVisible = ref(false)
const hintText = ref('')
const hintStyle = ref({})
const hintPlacement = ref('bottom')
const activeHintTarget = ref(null)
const hoverTargets = [
    'a',
    'a *',
    'button',
    'button *',
    '[role="button"]',
    '[role="button"] *',
    '[hint-u]',
    '[hint-u] *',
    '.pointer',
    '.pointer *',
    '.dropdown',
    '.dropdown *',
    '.table__grid__cell:not(:nth-child(1))',
    '.table__grid__cell *',
    '.pointer',
    '.pointer *',
    '.btn',
    '.btn *',
    'input',
    'textarea',
    'select',
    'label',
    'summary',
    '.table__grid__cell:not(:nth-child(1))',
    '.content__header',
    '.content__header *',
    '.content__body',
    '.content__body *',
    '.nav__link__a',
    '.content',
    '.close__btn',
    '.close__btn *',
    '.preview-download-btn',
    '.preview-download-btn *',
    '.viewer-icon-btn',
    '.viewer-icon-btn *',
    '.mobile-only-picker-link'
]
const hoverTargetsNone = ['input', 'textarea', 'select', '.table__grid__cell']
const HOVER_SELECTOR = [...new Set(hoverTargets)].join(',')
const HOVER_NONE_SELECTOR = hoverTargetsNone.join(',')
const getInitialX = () =>
    typeof window !== 'undefined' && typeof window.lastMouseX === 'number'
        ? window.lastMouseX
        : window.innerWidth / 2
const getInitialY = () =>
    typeof window !== 'undefined' && typeof window.lastMouseY === 'number'
        ? window.lastMouseY
        : window.innerHeight / 2
const position = ref({ x: getInitialX(), y: getInitialY() })
const positionTwo = ref({ x: getInitialX(), y: getInitialY() })
const targetPosition = ref({ x: getInitialX(), y: getInitialY() })
let animationFrame = null
let isAnimating = false
let lastFrameTime = 0
let colorSampleTimer = 0
let currentAdaptiveColor = 'var(--main-color)'
let lastAppliedAdaptiveColor = null
const COLOR_SAMPLE_INTERVAL = 80
const CURSOR_RING_DECAY = 12
const CURSOR_DOT_DECAY = 24
const isElement = (target) => target instanceof Element
const closest = (target, selector) => {
    if (!isElement(target)) return null
    return target.closest(selector)
}
const matchesSelector = (target, selector) => {
    if (!isElement(target)) return false
    return Boolean(target.closest(selector))
}
const getHintTarget = (target) => {
    const hintTarget = closest(target, '[hint-u]')
    if (!hintTarget) return null
    if (hintTarget.closest('#app-floating-actions')) return null
    if (hintTarget.closest('.dropdown__open, .app-select.is-open, .app-dropdown.dropdown__open')) {
        return null
    }
    if (hintTarget.closest(':disabled, [aria-disabled="true"], .disabled, .is-disabled')) {
        return null
    }
    return hintTarget
}
const readHint = (target) =>
    String(target?.getAttribute('hint-u') || target?.getAttribute('aria-label') || '').trim()
const updateHoverState = (target) => {
    isHovered.value = matchesSelector(target, HOVER_SELECTOR)
    isHoveredImpo.value = matchesSelector(target, HOVER_NONE_SELECTOR)
}
const hideHint = () => {
    hintVisible.value = false
    hintText.value = ''
    activeHintTarget.value = null
}
const positionHint = () => {
    const target = activeHintTarget.value
    if (!target || !document.body.contains(target)) {
        hideHint()
        return
    }
    const zoom = getUiScale()
    const rawRect = target.getBoundingClientRect()
    const rect = {
        left: rawRect.left / zoom,
        top: rawRect.top / zoom,
        bottom: rawRect.bottom / zoom,
        width: rawRect.width / zoom
    }
    const tip = hintEl.value
    const edge = 12
    const gap = 10
    const tipWidth = tip?.offsetWidth || Math.min(280, Math.max(94, hintText.value.length * 8 + 28))
    const tipHeight = tip?.offsetHeight || 36
    const viewportWidth = window.innerWidth / zoom
    const viewportHeight = window.innerHeight / zoom
    let targetCenterX = rect.left + rect.width / 2
    let left = targetCenterX
    left = Math.max(edge + tipWidth / 2, Math.min(left, viewportWidth - edge - tipWidth / 2))
    let top = rect.bottom + gap
    let placement = 'bottom'
    if (top + tipHeight > viewportHeight - edge) {
        top = rect.top - gap - tipHeight
        placement = 'top'
    }
    if (top < edge) {
        top = Math.max(edge, Math.min(viewportHeight - edge - tipHeight, rect.bottom + gap))
        placement = 'bottom'
    }
    hintPlacement.value = placement
    hintStyle.value = {
        left: `${Math.round(left)}px`,
        top: `${Math.round(top)}px`
    }
}
const showHintForTarget = async (target) => {
    const hintTarget = getHintTarget(target)
    if (!hintTarget) {
        hideHint()
        return
    }
    const value = readHint(hintTarget)
    if (!value) {
        hideHint()
        return
    }
    activeHintTarget.value = hintTarget
    hintText.value = value
    hintVisible.value = true
    await nextTick()
    positionHint()
}
const refreshHintForTarget = (target) => {
    const hintTarget = getHintTarget(target) || activeHintTarget.value
    if (!hintTarget) {
        hideHint()
        return
    }
    const value = readHint(hintTarget)
    if (!value) {
        hideHint()
        return
    }
    activeHintTarget.value = hintTarget
    hintVisible.value = true
    if (hintText.value !== value) {
        hintText.value = value
        void nextTick(positionHint)
        return
    }
    positionHint()
}
const refreshHintAtPointer = () => {
    if (!hintVisible.value && !activeHintTarget.value) return
    const target = document.elementFromPoint(targetPosition.value.x, targetPosition.value.y)
    refreshHintForTarget(target)
}
const handleMouseMove = (event) => {
    const margin = 1
    const w = window.innerWidth
    const h = window.innerHeight
    isOutOfBounds.value =
        event.clientX < margin ||
        event.clientX > w - margin ||
        event.clientY < margin ||
        event.clientY > h - margin
    const clampedX = Math.max(0, Math.min(event.clientX, w))
    const clampedY = Math.max(0, Math.min(event.clientY, h))
    if (!hasMoved.value) {
        position.value = { x: clampedX, y: clampedY }
        positionTwo.value = { x: clampedX, y: clampedY }
        targetPosition.value = { x: clampedX, y: clampedY }
        hasMoved.value = true
    } else {
        targetPosition.value = { x: clampedX, y: clampedY }
    }
    window.lastMouseX = clampedX
    window.lastMouseY = clampedY
    updateHoverState(event.target)
    if (hintVisible.value || getHintTarget(event.target)) {
        refreshHintForTarget(event.target)
    }
}
const handleMouseOver = (event) => {
    isOutOfBounds.value = false
    updateHoverState(event.target)
    void showHintForTarget(event.target)
}
const handleMouseOut = (event) => {
    if (!event.relatedTarget && !event.toElement) {
        isOutOfBounds.value = true
        hideHint()
        return
    }
    updateHoverState(event.relatedTarget)
    const fromHintTarget = getHintTarget(event.target)
    const toHintTarget = getHintTarget(event.relatedTarget)
    if (
        activeHintTarget.value &&
        fromHintTarget === activeHintTarget.value &&
        toHintTarget !== activeHintTarget.value
    ) {
        hideHint()
    }
}
const handleFocusIn = (event) => {
    updateHoverState(event.target)
    void showHintForTarget(event.target)
}
const handleFocusOut = (event) => {
    const fromHintTarget = getHintTarget(event.target)
    const toHintTarget = getHintTarget(event.relatedTarget)
    if (
        activeHintTarget.value &&
        fromHintTarget === activeHintTarget.value &&
        toHintTarget !== activeHintTarget.value
    ) {
        hideHint()
    }
}
let pointerRefreshRaf = null
const refreshHoverAtPointer = () => {
    pointerRefreshRaf = null
    if (!pc__active.value || !hasMoved.value || !isTabFocused.value) return
    const x = targetPosition.value.x
    const y = targetPosition.value.y
    if (!Number.isFinite(x) || !Number.isFinite(y)) return
    const target = document.elementFromPoint(x, y)
    if (!target) return
    updateHoverState(target)
    if (hintVisible.value || getHintTarget(target)) {
        refreshHintForTarget(target)
    } else if (activeHintTarget.value) {
        hideHint()
    }
}
const schedulePointerRefresh = () => {
    if (pointerRefreshRaf !== null) return
    pointerRefreshRaf = requestAnimationFrame(refreshHoverAtPointer)
}
let scrollFrameRaf = null
const handleScrollOrResize = () => {
    if (scrollFrameRaf !== null) return
    scrollFrameRaf = requestAnimationFrame(() => {
        scrollFrameRaf = null
        checkPointerSupport()
        if (hintVisible.value) {
            positionHint()
        }
        schedulePointerRefresh()
    })
}
const handleMouseDown = () => {
    isClicked.value = true
    requestAnimationFrame(refreshHintAtPointer)
}
const handleMouseUp = () => {
    isClicked.value = false
    requestAnimationFrame(refreshHintAtPointer)
}
const handleDocumentClick = () => {
    requestAnimationFrame(() => {
        requestAnimationFrame(refreshHintAtPointer)
    })
}
const handleWindowBlur = () => {
    isTabFocused.value = false
    hideHint()
    disableAnimation()
}
const handleWindowFocus = () => {
    isTabFocused.value = true
    if (pc__active.value) {
        enableAnimation()
    }
}
const handleVisibilityChange = () => {
    if (document.hidden) {
        handleWindowBlur()
    } else if (document.hasFocus()) {
        handleWindowFocus()
    }
}
const checkPointerSupport = () => {
    const hasFinePointer = window.matchMedia?.('(any-pointer: fine)').matches ?? true
    const shouldBeActive = hasFinePointer
    if (shouldBeActive !== pc__active.value) {
        pc__active.value = shouldBeActive
        if (pc__active.value && isTabFocused.value) {
            enableAnimation()
        } else {
            disableAnimation()
        }
    }
}
const enableAnimation = () => {
    if (isAnimating) return
    isAnimating = true
    lastFrameTime = 0
    document.addEventListener('mousemove', handleMouseMove, { passive: true })
    animationFrame = requestAnimationFrame(renderCursors)
}
const renderCursors = (timestamp) => {
    if (!isAnimating) return
    if (!lastFrameTime) lastFrameTime = timestamp
    const dt = Math.min((timestamp - lastFrameTime) / 1000, 0.1)
    lastFrameTime = timestamp
    const ringFactor = 1 - Math.exp(-CURSOR_RING_DECAY * dt)
    const dotFactor = 1 - Math.exp(-CURSOR_DOT_DECAY * dt)
    position.value.x += (targetPosition.value.x - position.value.x) * ringFactor
    position.value.y += (targetPosition.value.y - position.value.y) * ringFactor
    positionTwo.value.x += (targetPosition.value.x - positionTwo.value.x) * dotFactor
    positionTwo.value.y += (targetPosition.value.y - positionTwo.value.y) * dotFactor
    colorSampleTimer += dt * 1000
    if (colorSampleTimer >= COLOR_SAMPLE_INTERVAL) {
        colorSampleTimer = 0
        currentAdaptiveColor = getAdaptivePointerColor(
            Math.round(positionTwo.value.x),
            Math.round(positionTwo.value.y)
        )
    }
    const zoom = getUiScale()
    if (cursor.value) {
        cursor.value.style.transform = `translate3d(${position.value.x / zoom}px, ${position.value.y / zoom}px, 0) translate(-50%, -50%)`
    }
    if (cursor_2.value) {
        cursor_2.value.style.transform = `translate3d(${positionTwo.value.x / zoom}px, ${positionTwo.value.y / zoom}px, 0) translate(-50%, -50%)`
    }
    if (currentAdaptiveColor !== lastAppliedAdaptiveColor) {
        if (cursor.value) {
            cursor.value.style.boxShadow = `0 0 0 2px ${currentAdaptiveColor}, 0 2px 8px var(--black-solid-mutted-25)`
        }
        if (cursor_2.value) {
            cursor_2.value.style.backgroundColor = currentAdaptiveColor
        }
        lastAppliedAdaptiveColor = currentAdaptiveColor
    }
    animationFrame = requestAnimationFrame(renderCursors)
}
const disableAnimation = () => {
    if (!isAnimating) return
    isAnimating = false
    lastFrameTime = 0
    colorSampleTimer = 0
    currentAdaptiveColor = 'var(--main-color)'
    lastAppliedAdaptiveColor = null
    document.removeEventListener('mousemove', handleMouseMove)
    if (animationFrame !== null) {
        cancelAnimationFrame(animationFrame)
        animationFrame = null
    }
}
onMounted(() => {
    checkPointerSupport()
    if (pc__active.value && isTabFocused.value) {
        enableAnimation()
    }
    document.addEventListener('mouseover', handleMouseOver, true)
    document.addEventListener('mouseout', handleMouseOut, true)
    document.addEventListener('focusin', handleFocusIn, true)
    document.addEventListener('focusout', handleFocusOut, true)
    document.addEventListener('mousedown', handleMouseDown, true)
    document.addEventListener('mouseup', handleMouseUp, true)
    document.addEventListener('click', handleDocumentClick, true)
    document.addEventListener('mouseleave', handleMouseUp)
    document.addEventListener('visibilitychange', handleVisibilityChange)
    window.addEventListener('resize', handleScrollOrResize)
    window.addEventListener('scroll', handleScrollOrResize, { capture: true, passive: true })
    window.addEventListener('blur', handleWindowBlur)
    window.addEventListener('focus', handleWindowFocus)
})
onUnmounted(() => {
    if (pointerRefreshRaf !== null) {
        cancelAnimationFrame(pointerRefreshRaf)
        pointerRefreshRaf = null
    }
    if (scrollFrameRaf !== null) {
        cancelAnimationFrame(scrollFrameRaf)
        scrollFrameRaf = null
    }
    document.removeEventListener('mouseover', handleMouseOver, true)
    document.removeEventListener('mouseout', handleMouseOut, true)
    document.removeEventListener('focusin', handleFocusIn, true)
    document.removeEventListener('focusout', handleFocusOut, true)
    document.removeEventListener('mousedown', handleMouseDown, true)
    document.removeEventListener('mouseup', handleMouseUp, true)
    document.removeEventListener('click', handleDocumentClick, true)
    document.removeEventListener('mouseleave', handleMouseUp)
    document.removeEventListener('visibilitychange', handleVisibilityChange)
    window.removeEventListener('resize', handleScrollOrResize)
    window.removeEventListener('scroll', handleScrollOrResize, { capture: true })
    window.removeEventListener('blur', handleWindowBlur)
    window.removeEventListener('focus', handleWindowFocus)
    hideHint()
    disableAnimation()
})
</script>
<template>
    <teleport to="body">
        <transition name="k-scale">
            <div
                v-if="pc__active"
                ref="cursor"
                class="custom-cursor"
                :class="[
                    { 'pointered-1': isHovered },
                    { pointered__none: isHoveredImpo },
                    { cursor__clicked: isClicked },
                    { 'cursor-hidden': !hasMoved || !isTabFocused },
                    { 'cursor-out-of-bounds': isOutOfBounds || !isTabFocused }
                ]"
            />
        </transition>
        <transition name="k-scale">
            <div
                v-if="pc__active"
                ref="cursor_2"
                class="custom-cursor custom-cursor-secondary"
                :class="[
                    { pointered: isHovered },
                    { pointered__none: isHoveredImpo },
                    { 'cursor-hidden': !hasMoved || !isTabFocused },
                    { 'cursor-out-of-bounds': isOutOfBounds || !isTabFocused }
                ]"
            />
        </transition>
        <div
            v-if="pc__active && hintVisible"
            ref="hintEl"
            class="custom-cursor-hint u__s"
            :class="`custom-cursor-hint--${hintPlacement}`"
            :style="hintStyle"
            aria-hidden="true"
        >
            {{ hintText }}
        </div>
    </teleport>
</template>
<style scoped>
.custom-cursor {
    position: fixed;
    top: 0;
    left: 0;
    width: 14px;
    height: 14px;
    background-color: var(--transparent);
    box-shadow:
        0 0 0 2px var(--main-color),
        0 2px 8px var(--black-mutted-4);
    border-radius: 100%;
    pointer-events: none;
    transition:
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        width var(--motion-duration-standard) var(--motion-ease-standard),
        height var(--motion-duration-standard) var(--motion-ease-standard),
        opacity var(--motion-duration-standard) var(--motion-ease-standard);
    z-index: 2147483646;
    will-change: transform;
    backface-visibility: hidden;
}

.cursor-hidden {
    opacity: 0 !important;
    transition: none !important;
}

.custom-cursor.custom-cursor-secondary,
.custom-cursor-secondary {
    width: 4px;
    height: 4px;
    background-color: var(--interactive-color);
    box-shadow: 0 2px 8px var(--black-mutted-4);
    border-radius: 100%;
    z-index: 2147483647;
    will-change: transform;
    backface-visibility: hidden;
}

.pointered__none {
    width: 0;
    height: 0;
    opacity: 0;
}

.cursor-out-of-bounds {
    opacity: 0 !important;
    pointer-events: none !important;
    transition: opacity var(--motion-duration-standard) var(--motion-ease-standard) !important;
}

.cursor__clicked {
    width: 24px;
    height: 24px;
}

.pointered-1 {
    width: 0;
    height: 0;
    opacity: 0;
}

.pointered {
    width: 0;
    height: 0;
    opacity: 0;
}

.custom-cursor-hint {
    position: fixed;
    z-index: 2147483647;
    max-width: min(280px, calc(94vw / var(--ui-scale, 1)));
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow:
        0 6px 14px var(--black-mutted-1),
        var(--shadow-outline-surface);
    font-size: var(--font-size-13);
    font-weight: 600;
    line-height: 1.25;
    white-space: nowrap;
    pointer-events: none;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    transform: translateX(-50%);
}
</style>
