export function getAppTransitionDuration(multiplier = 1) {
    if (typeof document === 'undefined') return 300 * multiplier
    if (document.documentElement.dataset.animations === 'false' ||
        globalThis.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return 0
    const value = getComputedStyle(document.documentElement)
        .getPropertyValue('--app-transition-speed').trim()
    const milliseconds = Number.parseFloat(value) * (value.endsWith('ms') ? 1 : 1000)
    return Math.max(0, Math.round((Number.isFinite(milliseconds) ? milliseconds : 300) * multiplier))
}

export function getMotionScrollBehavior() {
    return getAppTransitionDuration() ? 'smooth' : 'instant'
}
