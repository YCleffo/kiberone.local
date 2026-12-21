import { afterEach, describe, expect, it } from 'vitest'
import { getAppTransitionDuration, getMotionScrollBehavior } from '@/shared/lib/motion.js'

describe('application motion preferences', () => {
    afterEach(() => {
        document.documentElement.style.removeProperty('--app-transition-speed')
        document.documentElement.removeAttribute('data-animations')
    })

    it('uses the current shared speed for JavaScript transition timers', () => {
        document.documentElement.style.setProperty('--app-transition-speed', '0.15s')
        expect(getAppTransitionDuration()).toBe(150)
        expect(getAppTransitionDuration(2 / 3)).toBe(100)
        document.documentElement.style.setProperty('--app-transition-speed', '600ms')
        expect(getAppTransitionDuration(2 / 3)).toBe(400)
    })

    it('disables motion timers and animated scrolling when animations are disabled', () => {
        document.documentElement.style.setProperty('--app-transition-speed', '0s')
        document.documentElement.dataset.animations = 'false'
        expect(getAppTransitionDuration()).toBe(0)
        expect(getMotionScrollBehavior()).toBe('instant')
    })
})
