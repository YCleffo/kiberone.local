import { describe, it, expect, vi } from 'vitest'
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
            return () => { }
        }
    })
    const container = document.createElement('div')
    app.mount(container)
    return [result, app]
}

describe('useNavigationShadow', () => {
    it('initializes references with default values', () => {
        const [shadow, app] = withSetup(() => useNavigationShadow())
        expect(shadow.moveX.value).toBeNull()
        expect(shadow.moveY.value).toBeNull()
        expect(shadow.isVisible.value).toBe(false)
        expect(shadow.shadowWidth.value).toBe('80px')
        expect(shadow.shadowWidthMobile.value).toBe('60px')
        app.unmount()
    })

    it('updates shadow coordinates on updateShadow', () => {
        const [shadow, app] = withSetup(() => useNavigationShadow())
        const fakeEvent = {
            currentTarget: {
                offsetLeft: 150,
                offsetWidth: 20
            }
        }
        shadow.updateShadow(fakeEvent)
        expect(shadow.moveX.value).toBe('150px')
        expect(shadow.shadowWidth.value).toBe('20px')
        expect(shadow.isVisible.value).toBe(true)
        app.unmount()
    })

    it('updates shadow mobile coordinates on updateShadowMobile', () => {
        const [shadow, app] = withSetup(() => useNavigationShadow())
        const fakeEvent = {
            currentTarget: {
                offsetTop: 200,
                offsetHeight: 20
            }
        }
        shadow.updateShadowMobile(fakeEvent)
        expect(shadow.moveY.value).toBe('200px')
        expect(shadow.shadowWidthMobile.value).toBe('20px')
        expect(shadow.isVisible.value).toBe(true)
        app.unmount()
    })
})
