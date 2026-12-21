import { getUiScale } from '@/shared/lib/uiScale.js'
import { onBeforeUnmount, watch } from 'vue'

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
    const gap = 10
    const leftSpace = x - gap - margin
    const rightSpace = viewportWidth - margin - x - gap
    const bottomSpace = viewportHeight - margin - y - gap
    const topSpace = y - gap - margin
    const placeLeft = rightSpace < width && (leftSpace >= width || leftSpace > rightSpace)
    const placeBelow = bottomSpace >= height || (topSpace < height && bottomSpace >= topSpace)
    const left = placeLeft ? x - gap - width : x + gap
    const top = placeBelow ? y + gap : y - gap - height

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
        point = { clientX: pointValue.clientX, clientY: pointValue.clientY }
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
        measure()
        if (typeof ResizeObserver !== 'undefined') {
            observer = new ResizeObserver(measure)
            observer.observe(element)
        }
        window.addEventListener('resize', measure, { passive: true })
    }, { flush: 'sync' })

    onBeforeUnmount(disconnect)
    return { move, measure }
}
