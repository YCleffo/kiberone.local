import { describe, it, expect, vi } from 'vitest'
import { createApp, ref } from 'vue'
import { useNavigationShadow } from '../../shared/lib/composables/useNavigationShadow'

vi.mock('vue-router', () => ({
    useRoute: () => ({ path: '/test-path' })
}))

function withSetup(vertical = false, container = ref(null)) {
    let result
    const app = createApp({
        setup() {
            result = useNavigationShadow(container, vertical)
            return () => {}
        }
    })
    app.mount(document.createElement('div'))
    return [result, app]
}

describe('useNavigationShadow', () => {
    it('starts hidden when no navigation link is active', () => {
        const [shadow, app] = withSetup()
        expect(shadow.isVisible.value).toBe(false)
        expect(shadow.snapPosition.value).toBe(true)
        app.unmount()
    })

    it('positions an initially hidden marker immediately and slides only on a subsequent hover', () => {
        const [shadow, app] = withSetup()
        shadow.updateShadow({ currentTarget: { offsetLeft: 150, offsetWidth: 20 } })
        expect(shadow.isVisible.value).toBe(true)
        expect(shadow.isPreview.value).toBe(true)
        expect(shadow.snapPosition.value).toBe(true)
        expect(parseFloat(shadow.offset.value)).toBeCloseTo(153.6, 3)
        expect(parseFloat(shadow.size.value)).toBeCloseTo(12.8, 3)

        shadow.updateShadow({ currentTarget: { offsetLeft: 170, offsetWidth: 20 } })
        expect(shadow.snapPosition.value).toBe(false)
        expect(parseFloat(shadow.offset.value)).toBeCloseTo(173.6, 3)

        shadow.resetShadow()
        expect(shadow.isVisible.value).toBe(false)
        expect(parseFloat(shadow.offset.value)).toBeCloseTo(173.6, 3)
        shadow.updateShadow({ currentTarget: { offsetLeft: 0, offsetWidth: 20 } })
        expect(shadow.snapPosition.value).toBe(true)
        expect(parseFloat(shadow.offset.value)).toBeCloseTo(3.6, 3)
        app.unmount()
    })

    it('immediately positions the vertical marker using the link height', () => {
        const [shadow, app] = withSetup(true)
        shadow.updateShadow({ currentTarget: { offsetTop: 200, offsetHeight: 20 } })
        expect(parseFloat(shadow.offset.value)).toBeCloseTo(203.6, 3)
        expect(parseFloat(shadow.size.value)).toBeCloseTo(12.8, 3)
        expect(shadow.isVisible.value).toBe(true)
        app.unmount()
    })

    it('returns to the active link in its own navigation container', () => {
        const activeLink = { offsetLeft: 80, offsetWidth: 80 }
        const container = ref({ querySelector: () => ({ closest: () => activeLink }) })
        const [shadow, app] = withSetup(false, container)
        expect(shadow.isVisible.value).toBe(true)
        expect(parseFloat(shadow.offset.value)).toBeCloseTo(94.4, 3)
        shadow.updateShadow({ currentTarget: { offsetLeft: 160, offsetWidth: 80 } })
        shadow.resetShadow()
        expect(parseFloat(shadow.offset.value)).toBeCloseTo(94.4, 3)
        expect(shadow.isPreview.value).toBe(false)
        app.unmount()
    })

    it('scales shadow immediately on press and release', () => {
        const [shadow, app] = withSetup()
        const event = { currentTarget: { offsetLeft: 100, offsetWidth: 80 } }
        shadow.clickShadow(event)
        expect(shadow.isPressed.value).toBe(true)
        expect(shadow.isPreview.value).toBe(true)
        expect(parseFloat(shadow.size.value)).toBeCloseTo(51.2, 3)
        shadow.clickShadowUp(event)
        expect(shadow.isPressed.value).toBe(false)
        app.unmount()
    })
})
