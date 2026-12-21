import { getUiScale } from '@/shared/lib/uiScale.js'
import { onBeforeUnmount, watch } from 'vue'

const compactCursors = new Set(['', 'auto', 'default', 'pointer', 'text', 'vertical-text', 'none'])

export function getTooltipShowDelay() {
    const value = getComputedStyle(document.documentElement).getPropertyValue('--tooltip-show-delay').trim()
    const delay = Number.parseFloat(value) * (value.endsWith('ms') ? 1 : 1000)
    return Number.isFinite(delay) ? Math.max(0, delay) : 100
}

export function getTooltipAnchor(element) {
    const rect = element.getBoundingClientRect()
    return { clientX: rect.left + rect.width / 2, clientY: rect.bottom }
}

function getTooltipViewport() {
    const zoom = getUiScale()
    return { zoom, width: window.innerWidth / zoom, height: window.innerHeight / zoom }
}

export function getPointerTooltipPosition(point, element, viewport = getTooltipViewport()) {
    const { zoom, width: viewportWidth, height: viewportHeight } = viewport
    const x = point.clientX / zoom
    const y = point.clientY / zoom
    const width = element?.offsetWidth || 0
    const height = element?.offsetHeight || 0
    const margin = 8
    // Native help, forbidden and progress cursors have decorations beyond the hotspot.
    // The operating-system cursor does not follow the site's interface zoom.
    const gapY = 10
    const gapX = compactCursors.has(point.cursor || '') ? 10 : Math.max(10, 32 / zoom)
    const leftSpace = x - gapX - margin
    const rightSpace = viewportWidth - margin - x - gapX
    const bottomSpace = viewportHeight - margin - y - gapY
    const topSpace = y - gapY - margin
    const placeLeft = rightSpace < width && (leftSpace >= width || leftSpace > rightSpace)
    const placeBelow = bottomSpace >= height || (topSpace < height && bottomSpace >= topSpace)
    const left = placeLeft ? x - gapX - width : x + gapX
    const top = placeBelow ? y + gapY : y - gapY - height

    return {
        x: Math.max(margin, Math.min(left, viewportWidth - width - margin)),
        y: Math.max(margin, Math.min(top, viewportHeight - height - margin))
    }
}

// Measure only when the tooltip mounts or changes size; movement only updates its transform.
export function usePointerTooltipPosition(elementRef) {
    let element = null
    let positioner = null
    let point = null
    let size = null
    let viewport = null
    let observer = null
    let cursorTarget = null
    let cursor = ''

    function render() {
        if (!positioner || !point || !size || !viewport) return
        const { x, y } = getPointerTooltipPosition(point, size, viewport)
        positioner.style.transform = `translate3d(${x}px, ${y}px, 0)`
    }

    function measure() {
        if (!element) return
        size = { offsetWidth: element.offsetWidth, offsetHeight: element.offsetHeight }
        viewport = getTooltipViewport()
        render()
    }

    function move(pointValue) {
        const target = pointValue.target instanceof Element ? pointValue.target : null
        if (target !== cursorTarget) {
            cursorTarget = target
            cursor = target ? getComputedStyle(target).cursor : ''
        }
        point = { clientX: pointValue.clientX, clientY: pointValue.clientY, cursor }
        render()
    }

    function disconnect() {
        observer?.disconnect()
        observer = null
        window.removeEventListener('resize', measure)
        element = null
        positioner = null
    }

    watch(elementRef, (next) => {
        disconnect()
        if (!next) return
        element = next
        positioner = next.parentElement
        // A mouseenter on a wrapper may target the wrapper instead of its help icon.
        if (point && cursorTarget) {
            const hitTarget = document.elementFromPoint?.(point.clientX, point.clientY)
            if (hitTarget) {
                cursorTarget = hitTarget
                cursor = getComputedStyle(hitTarget).cursor
                point.cursor = cursor
            }
        }
        measure()
        if (typeof ResizeObserver !== 'undefined') {
            observer = new ResizeObserver(measure)
            observer.observe(element)
        }
        window.addEventListener('resize', measure, { passive: true })
    }, { flush: 'sync' })

    onBeforeUnmount(disconnect)
    return { move }
}
