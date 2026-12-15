import { describe, it, expect, vi, afterEach } from 'vitest'
import { createApp } from 'vue'
import { useNavigationShadow } from '../../shared/lib/composables/useNavigationShadow'

// Mock vue-router
vi.mock('vue-router', () => ({
    useRoute: () => ({
        path: '/test-path'
    })
}))

function withSetup(composable) {
    let result
    const app = createApp({
        setup() {
            result = composable()
            return () => {}
        }
    })
    const container = document.createElement('div')
    app.mount(container)
    return [result, app]
}

afterEach(() => {
    vi.useRealTimers()
})

describe('useNavigationShadow', () => {
    it('initializes references with default values', () => {
        const [shadow, app] = withSetup(() => useNavigationShadow())
        expect(shadow.moveX.value).toBeNull()
        expect(shadow.moveY.value).toBeNull()
        expect(shadow.isVisible.value).toBe(false)
        expect(shadow.isPreview.value).toBe(false)
        expect(shadow.isPressed.value).toBe(false)
        expect(shadow.shadowWidth.value).toBe('80px')
        expect(shadow.shadowWidthMobile.value).toBe('60px')
        app.unmount()
    })

    it('updates shadow coordinates with delayed hover preview', () => {
        vi.useFakeTimers()
        const [shadow, app] = withSetup(() => useNavigationShadow())
        const fakeEvent = {
            currentTarget: {
                offsetLeft: 150,
                offsetWidth: 20
            }
        }
        shadow.updateShadow(fakeEvent)
        expect(shadow.isVisible.value).toBe(false)
        vi.advanceTimersByTime(80)
        expect(shadow.isPreview.value).toBe(true)
        expect(parseFloat(shadow.moveX.value)).toBeCloseTo(153.6, 3)
        expect(parseFloat(shadow.shadowWidth.value)).toBeCloseTo(12.8, 3)
        expect(shadow.isVisible.value).toBe(true)
        app.unmount()
    })

    it('updates shadow mobile coordinates on updateShadowMobile', () => {
        vi.useFakeTimers()
        const [shadow, app] = withSetup(() => useNavigationShadow())
        const fakeEvent = {
            currentTarget: {
                offsetTop: 200,
                offsetHeight: 20
            }
        }
        shadow.updateShadowMobile(fakeEvent)
        vi.advanceTimersByTime(80)
        expect(parseFloat(shadow.moveY.value)).toBeCloseTo(203.6, 3)
        expect(parseFloat(shadow.shadowWidthMobile.value)).toBeCloseTo(12.8, 3)
        expect(shadow.isVisible.value).toBe(true)
        app.unmount()
    })

    it('scales shadow immediately on press and release', () => {
        const [shadow, app] = withSetup(() => useNavigationShadow())
        const fakeEvent = {
            currentTarget: {
                offsetLeft: 100,
                offsetWidth: 80
            }
        }
        shadow.clickShadow(fakeEvent)
        expect(shadow.isPressed.value).toBe(true)
        expect(shadow.isPreview.value).toBe(true)
        expect(parseFloat(shadow.shadowWidth.value)).toBeCloseTo(51.2, 3)
        shadow.clickShadowUp(fakeEvent)
        expect(shadow.isPressed.value).toBe(false)
        app.unmount()
    })
})
