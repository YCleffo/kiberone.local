<script setup>
import { onMounted, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AppTooltipTransition from './AppTooltipTransition.vue'
import { usePointerTooltipPosition, getTooltipAnchor, getTooltipShowDelay } from '@/shared/lib/tooltipPosition.js'

const tooltip = ref(null)
const text = ref('')
const visible = ref(false)
const { move } = usePointerTooltipPosition(tooltip)
const route = useRoute()
let activeTarget = null
let activeLabel = ''
let lastPointerTarget = null
let nativeTitleTarget = null
let nativeTitle = ''
let lastPoint = null
let showTimer = null

function restoreTitle() {
    if (nativeTitleTarget && !nativeTitleTarget.hasAttribute('title')) {
        nativeTitleTarget.setAttribute('title', nativeTitle)
    }
    nativeTitleTarget = null
    nativeTitle = ''
}

function suppressNativeTitle(target) {
    const titled = target.closest('[title]')
    if (nativeTitleTarget && nativeTitleTarget.contains(target) &&
        (!titled || (titled !== nativeTitleTarget && titled.contains(nativeTitleTarget)))) return
    if (nativeTitleTarget !== titled) restoreTitle()
    if (titled) {
        nativeTitleTarget = titled
        nativeTitle = titled.getAttribute('title') || ''
        titled.removeAttribute('title')
    }
}

function hideVisual() {
    clearTimeout(showTimer)
    showTimer = null
    visible.value = false
    activeTarget = null
    activeLabel = ''
    lastPointerTarget = null
    lastPoint = null
}

function hide() {
    hideVisual()
    restoreTitle()
}

function findTarget(target) {
    if (!(target instanceof Element)) return null
    if (target.closest('[data-app-tooltip], .dropdown__open, .app-select.is-open, [aria-expanded="true"], .app-tooltip')) return null
    const candidate = target.closest('[hint-u]') ||
        (nativeTitleTarget?.contains(target) ? nativeTitleTarget : target.closest('[title]')) ||
        target.closest('#app-floating-actions [aria-label]')
    if (!candidate || candidate.closest(':disabled, [aria-disabled="true"], .disabled, .is-disabled, #app-floating-pagination')) return null
    return candidate
}

function show(target, point) {
    if (!(target instanceof Element)) return
    if (lastPointerTarget !== target || target.closest('[title]')) suppressNativeTitle(target)
    lastPointerTarget = target
    const candidate = findTarget(target)
    const label = String(candidate?.getAttribute('hint-u') ||
        (candidate === nativeTitleTarget ? nativeTitle : candidate?.getAttribute('title')) ||
        candidate?.getAttribute('aria-label') || '').trim()
    if (!candidate || !label || document.body.classList.contains('typing-pointer-guard')) {
        if (activeTarget || visible.value || showTimer !== null) hideVisual()
        lastPointerTarget = target
        return
    }
    const changed = activeTarget !== candidate || activeLabel !== label
    lastPoint = point
    if (!changed) {
        if (visible.value) move(point)
        return
    }

    clearTimeout(showTimer)
    visible.value = false
    activeTarget = candidate
    activeLabel = label
    showTimer = setTimeout(() => {
        showTimer = null
        if (activeTarget !== candidate || !candidate.isConnected || findTarget(candidate) !== candidate ||
            document.body.classList.contains('typing-pointer-guard')) {
            hideVisual()
            return
        }
        text.value = label
        move(lastPoint)
        visible.value = true
    }, getTooltipShowDelay())
}

function onPointer(event) {
    if (event.pointerType === 'touch') return
    show(event.target, event)
}

function onPointerOut(event) {
    if (!event.relatedTarget) hide()
}

function onFocus(event) {
    if (event.target instanceof Element && event.target.matches(':focus-visible')) {
        lastPointerTarget = null
        show(event.target, getTooltipAnchor(event.target))
    }
}

function onKeydown(event) {
    if (event.key === 'Escape') hideVisual()
}

watch(() => route.fullPath, hide)

onMounted(() => {
    document.addEventListener('pointerover', onPointer, true)
    document.addEventListener('pointermove', onPointer, { capture: true, passive: true })
    document.addEventListener('pointerout', onPointerOut, true)
    document.addEventListener('pointerdown', hideVisual, true)
    document.addEventListener('click', hideVisual, true)
    document.addEventListener('focusin', onFocus, true)
    document.addEventListener('focusout', hideVisual, true)
    document.addEventListener('keydown', onKeydown, true)
    window.addEventListener('scroll', hideVisual, true)
    window.addEventListener('blur', hide)
})

onBeforeUnmount(() => {
    hide()
    document.removeEventListener('pointerover', onPointer, true)
    document.removeEventListener('pointermove', onPointer, true)
    document.removeEventListener('pointerout', onPointerOut, true)
    document.removeEventListener('pointerdown', hideVisual, true)
    document.removeEventListener('click', hideVisual, true)
    document.removeEventListener('focusin', onFocus, true)
    document.removeEventListener('focusout', hideVisual, true)
    document.removeEventListener('keydown', onKeydown, true)
    window.removeEventListener('scroll', hideVisual, true)
    window.removeEventListener('blur', hide)
})
</script>

<template>
    <Teleport to="body">
        <AppTooltipTransition :visible="visible">
            <div
                ref="tooltip"
                class="app-tooltip app-tooltip--sm app-pointer-tooltip"
                role="tooltip"
            >
                {{ text }}
            </div>
        </AppTooltipTransition>
    </Teleport>
</template>
