<script setup>
import { onMounted, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AppTooltipPositioner from './AppTooltipPositioner.vue'
import { usePointerTooltipPosition, getTooltipAnchor } from '@/shared/lib/tooltipPosition.js'

const tooltip = ref(null)
const text = ref('')
const visible = ref(false)
const { move, measure } = usePointerTooltipPosition(tooltip)
const route = useRoute()
let activeTarget = null
let activeLabel = ''
let lastPointerTarget = null
let nativeTitleTarget = null
let nativeTitle = ''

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
    visible.value = false
    activeTarget = null
    activeLabel = ''
    lastPointerTarget = null
}

function hide() {
    hideVisual()
    restoreTitle()
}

function findTarget(target) {
    if (target.closest('[data-app-tooltip], .app-tooltip')) return null
    const candidate = target.closest('[hint-u], [data-tooltip]') ||
        (nativeTitleTarget?.contains(target) ? nativeTitleTarget : null) ||
        target.closest('button[aria-label], a[aria-label], [role="button"][aria-label]')
    if (!candidate || candidate.closest(':disabled, [aria-disabled="true"], .disabled, .is-disabled')) return null
    return candidate
}

function show(target, point) {
    if (!(target instanceof Element)) return
    if (lastPointerTarget !== target || target.closest('[title]')) suppressNativeTitle(target)
    lastPointerTarget = target
    const candidate = findTarget(target)
    const label = String(candidate?.getAttribute('hint-u') || candidate?.getAttribute('data-tooltip') ||
        (candidate === nativeTitleTarget ? nativeTitle : candidate?.getAttribute('title')) ||
        candidate?.getAttribute('aria-label') || '').trim()
    if (!candidate || !label || document.body.classList.contains('typing-pointer-guard')) {
        if (activeTarget || visible.value) hideVisual()
        lastPointerTarget = target
        return
    }
    if (activeTarget !== candidate || activeLabel !== label) {
        activeTarget = candidate
        activeLabel = label
        text.value = label
    }
    move(point)
    visible.value = true
}

function onPointer(event) {
    if (event.pointerType === 'touch' || event.buttons) return
    show(event.target, event)
}

function onPointerOut(event) {
    const next = event.relatedTarget
    if (!(next instanceof Element) || !(activeTarget || nativeTitleTarget)?.contains(next)) hide()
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

watch(text, measure, { flush: 'post' })
watch(() => route.fullPath, hide)

onMounted(() => {
    document.addEventListener('pointerover', onPointer, true)
    document.addEventListener('pointermove', onPointer, { capture: true, passive: true })
    document.addEventListener('pointerout', onPointerOut, true)
    document.addEventListener('pointerdown', hideVisual, true)
    document.addEventListener('click', hideVisual, true)
    document.addEventListener('focusin', onFocus, true)
    document.addEventListener('focusout', hide, true)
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
    document.removeEventListener('focusout', hide, true)
    document.removeEventListener('keydown', onKeydown, true)
    window.removeEventListener('scroll', hideVisual, true)
    window.removeEventListener('blur', hide)
})
</script>

<template>
    <Teleport to="body">
        <AppTooltipPositioner :visible="visible">
            <div
                ref="tooltip"
                class="app-tooltip app-tooltip--sm app-pointer-tooltip"
                role="tooltip"
            >
                {{ text }}
            </div>
        </AppTooltipPositioner>
    </Teleport>
</template>
