<script setup>
import { onMounted, onUnmounted, ref } from 'vue'
import { getAdaptivePointerColorFromElement } from '@/shared/lib/utils/adaptivePointerColor.js'
import { getUiScale } from '@/shared/lib/uiScale.js'
const cursor = ref(null)
const cursor_2 = ref(null)
const usesNativeCursor = ref(false)
const isClicked = ref(false)
const isOutOfBounds = ref(false)
const pc__active = ref(false)
const hasMoved = ref(typeof window !== 'undefined' && typeof window.lastMouseX === 'number')
const isTabFocused = ref(typeof document !== 'undefined' ? document.hasFocus() : true)
const getInitialX = () =>
    typeof window !== 'undefined' && typeof window.lastMouseX === 'number'
        ? window.lastMouseX
        : window.innerWidth / 2
const getInitialY = () =>
    typeof window !== 'undefined' && typeof window.lastMouseY === 'number'
        ? window.lastMouseY
        : window.innerHeight / 2
const targetPosition = ref({ x: getInitialX(), y: getInitialY() })
let animationFrame = null
let isAnimating = false
let lastAppliedAdaptiveColor = null
let colorTarget = null
let sampledColorTarget = null
const interactiveSelector = [
    '.pointer', 'a[href]', 'button', 'input:not([type="hidden"])', 'textarea', 'select', 'summary',
    '[contenteditable="true"]', '[role="button"]', '[role="link"]', '[role="tab"]',
    '[role="menuitem"]', '[role="checkbox"]', '[role="radio"]', '[role="switch"]',
    '[role="option"]', '[role="combobox"]', '[role="slider"]'
].join(',')
const updateHoverState = (target) => {
    if (!(target instanceof Element)) {
        usesNativeCursor.value = false
        return
    }
    if (target.closest(interactiveSelector)) {
        usesNativeCursor.value = true
        return
    }
    const cursorStyle = window.getComputedStyle(target).cursor
    usesNativeCursor.value = Boolean(cursorStyle && cursorStyle !== 'auto' && cursorStyle !== 'default')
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
    targetPosition.value = { x: clampedX, y: clampedY }
    colorTarget = event.target
    hasMoved.value = true
    window.lastMouseX = clampedX
    window.lastMouseY = clampedY
    if (animationFrame === null) animationFrame = requestAnimationFrame(renderCursors)
}
const handleMouseOver = (event) => {
    isOutOfBounds.value = false
    updateHoverState(event.target)
    colorTarget = event.target
    if (animationFrame === null && isAnimating) animationFrame = requestAnimationFrame(renderCursors)
}
const handleMouseOut = (event) => {
    if (!event.relatedTarget && !event.toElement) {
        isOutOfBounds.value = true
        return
    }
    updateHoverState(event.relatedTarget)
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
    colorTarget = target
    updateCursorColor()
}
const schedulePointerRefresh = () => {
    if (pointerRefreshRaf !== null) return
    pointerRefreshRaf = requestAnimationFrame(refreshHoverAtPointer)
}
const handleScrollOrResize = (event) => {
    if (event.type === 'resize') {
        checkPointerSupport()
        if (isAnimating && animationFrame === null) {
            animationFrame = requestAnimationFrame(renderCursors)
        }
    }
    schedulePointerRefresh()
}
const handleMouseDown = () => {
    isClicked.value = true
}
const handleMouseUp = () => {
    isClicked.value = false
    schedulePointerRefresh()
}
const handleWindowBlur = () => {
    isTabFocused.value = false
    disableAnimation()
}
const handleWindowFocus = () => {
    isTabFocused.value = true
    if (pc__active.value) {
        enableAnimation()
        schedulePointerRefresh()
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
    document.addEventListener('mousemove', handleMouseMove, { passive: true })
    animationFrame = requestAnimationFrame(renderCursors)
}
const renderCursors = () => {
    animationFrame = null
    if (!isAnimating) return
    updateHoverState(colorTarget)
    const zoom = getUiScale()
    const transform = `translate3d(${targetPosition.value.x / zoom}px, ${targetPosition.value.y / zoom}px, 0) translate(-50%, -50%)`
    if (cursor.value) {
        cursor.value.style.transform = transform
    }
    if (cursor_2.value) {
        cursor_2.value.style.transform = transform
    }
    updateCursorColor()
}
const updateCursorColor = () => {
    if (usesNativeCursor.value) {
        sampledColorTarget = null
        return
    }
    if (colorTarget === sampledColorTarget) return
    sampledColorTarget = colorTarget
    const currentAdaptiveColor = getAdaptivePointerColorFromElement(colorTarget)
    if (currentAdaptiveColor !== lastAppliedAdaptiveColor) {
        if (cursor.value) {
            cursor.value.style.boxShadow = `0 0 0 2px ${currentAdaptiveColor}, 0 2px 8px var(--black-solid-mutted-25)`
        }
        if (cursor_2.value) {
            cursor_2.value.style.backgroundColor = currentAdaptiveColor
        }
        lastAppliedAdaptiveColor = currentAdaptiveColor
    }
}
const disableAnimation = () => {
    if (!isAnimating) return
    isAnimating = false
    colorTarget = null
    sampledColorTarget = null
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
    schedulePointerRefresh()
    document.addEventListener('mouseover', handleMouseOver, true)
    document.addEventListener('mouseout', handleMouseOut, true)
    document.addEventListener('mousedown', handleMouseDown, true)
    document.addEventListener('mouseup', handleMouseUp, true)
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
    document.removeEventListener('mouseover', handleMouseOver, true)
    document.removeEventListener('mouseout', handleMouseOut, true)
    document.removeEventListener('mousedown', handleMouseDown, true)
    document.removeEventListener('mouseup', handleMouseUp, true)
    document.removeEventListener('mouseleave', handleMouseUp)
    document.removeEventListener('visibilitychange', handleVisibilityChange)
    window.removeEventListener('resize', handleScrollOrResize)
    window.removeEventListener('scroll', handleScrollOrResize, { capture: true })
    window.removeEventListener('blur', handleWindowBlur)
    window.removeEventListener('focus', handleWindowFocus)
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
                    { cursor__clicked: isClicked && !usesNativeCursor },
                    { 'cursor-native-hover': usesNativeCursor },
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
                    { 'cursor-native-hover': usesNativeCursor },
                    { 'cursor-hidden': !hasMoved || !isTabFocused },
                    { 'cursor-out-of-bounds': isOutOfBounds || !isTabFocused }
                ]"
            />
        </transition>
    </teleport>
</template>
<style scoped>
.custom-cursor {
    --cursor-move-duration: var(--motion-duration-fast);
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
        transform var(--cursor-move-duration) var(--motion-ease-out),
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
    --cursor-move-duration: var(--motion-duration-instant);
    width: 4px;
    height: 4px;
    background-color: var(--interactive-color);
    box-shadow: 0 2px 8px var(--black-mutted-4);
    border-radius: 100%;
    z-index: 2147483647;
    will-change: transform;
    backface-visibility: hidden;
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

.custom-cursor.cursor-native-hover {
    width: 0;
    height: 0;
    opacity: 0;
}

</style>
