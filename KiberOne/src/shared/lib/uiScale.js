const parseScale = (value) => {
    const parsed = Number.parseFloat(value)
    return Number.isFinite(parsed) && parsed > 0 ? parsed : 1
}

export const getUiScale = () => {
    if (typeof document === 'undefined') return 1
    const root = document.documentElement
    if (!root) return 1

    const inline = root.style?.getPropertyValue('--ui-scale')
    if (inline) return parseScale(inline)

    const currentZoom = Number(root.currentCSSZoom)
    if (Number.isFinite(currentZoom) && currentZoom > 0) return currentZoom

    if (typeof window !== 'undefined' && typeof window.getComputedStyle === 'function') {
        return parseScale(window.getComputedStyle(root).getPropertyValue('--ui-scale'))
    }
    return 1
}

export const toUiLayoutPx = (value) => Number(value || 0) / getUiScale()
