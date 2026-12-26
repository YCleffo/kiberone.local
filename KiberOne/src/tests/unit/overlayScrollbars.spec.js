import { describe, it, expect, beforeAll, beforeEach } from 'vitest'
import { initOverlayScrollbars } from '@/shared/lib/overlayScrollbars.js'

if (!globalThis.ResizeObserver) {
    globalThis.ResizeObserver = class ResizeObserverStub {
        observe() {}
        unobserve() {}
        disconnect() {}
    }
}

const tick = () => new Promise((resolve) => setTimeout(resolve, 0))

const makeContainer = (options = {}) => {
    const { scrollable = true, inside = null, className = 'scrollbar' } = options
    const host = inside ? document.createElement('div') : null
    if (host) {
        host.className = inside
        document.body.appendChild(host)
    }
    const el = document.createElement('div')
    el.className = className
    el.style.overflowY = 'auto'
    ;(host || document.body).appendChild(el)
    Object.defineProperty(el, 'scrollHeight', { value: scrollable ? 800 : 100, configurable: true })
    Object.defineProperty(el, 'clientHeight', { value: 100, configurable: true })
    Object.defineProperty(el, 'scrollWidth', { value: 100, configurable: true })
    Object.defineProperty(el, 'clientWidth', { value: 100, configurable: true })
    return el
}

describe('overlayScrollbars', () => {
    beforeAll(() => {
        initOverlayScrollbars()
    })

    beforeEach(() => {
        document.body.innerHTML = ''
    })

    it('creates an absolute overlay track for a scrollable .scrollbar container', async () => {
        const el = makeContainer()
        await tick()

        const track = el.parentElement.querySelector('.overlay-scrollbar--y')
        expect(track).not.toBeNull()
        expect(track.parentElement).toBe(el.parentElement)
        expect(el.contains(track)).toBe(false)
        expect(track.querySelector('.overlay-scrollbar__thumb')).not.toBeNull()
    })

    it('hides the track by default and reveals it while the pointer is inside', async () => {
        const el = makeContainer()
        await tick()

        const track = el.parentElement.querySelector('.overlay-scrollbar--y')
        expect(track.classList.contains('overlay-scrollbar--visible')).toBe(false)

        el.dispatchEvent(new Event('mouseenter'))
        expect(track.classList.contains('overlay-scrollbar--visible')).toBe(true)

        el.dispatchEvent(new Event('mouseleave'))
        expect(track.classList.contains('overlay-scrollbar--visible')).toBe(false)
    })

    it('moves the thumb without measuring the content again on scroll', async () => {
        const el = makeContainer()
        await tick()
        const thumb = el.parentElement.querySelector('.overlay-scrollbar__thumb')
        const before = thumb.style.transform
        let measurements = 0
        Object.defineProperty(el, 'scrollHeight', {
            get() {
                measurements++
                return 800
            }
        })
        el.scrollTop = 350
        el.dispatchEvent(new Event('scroll'))
        expect(thumb.style.transform).not.toBe(before)
        expect(measurements).toBe(0)
    })

    it('keeps the horizontal track and thumb stationary on a vertical scroll', async () => {
        const el = makeContainer()
        el.style.overflowX = 'auto'
        Object.defineProperty(el, 'scrollWidth', { value: 500 })
        await tick()

        const track = el.parentElement.querySelector('.overlay-scrollbar--x')
        const before = track.style.cssText
        const thumb = track.querySelector('.overlay-scrollbar__thumb')
        const offset = thumb.style.transform
        el.scrollTop = 500
        el.dispatchEvent(new Event('scroll'))
        expect(track.style.cssText).toBe(before)
        expect(thumb.style.transform).toBe(offset)
    })

    it('skips containers that already have data-table tracks', async () => {
        makeContainer({ inside: 'app-data-table-frame' })
        await tick()

        expect(document.querySelector('.overlay-scrollbar')).toBeNull()
    })

    it('skips containers without overflow', async () => {
        makeContainer({ scrollable: false })
        await tick()

        expect(document.querySelector('.overlay-scrollbar')).toBeNull()
    })

    it('removes tracks when the container is detached', async () => {
        const el = makeContainer()
        await tick()
        expect(document.querySelector('.overlay-scrollbar')).not.toBeNull()

        el.remove()
        await tick()
        await tick()
        expect(document.querySelector('.overlay-scrollbar')).toBeNull()
    })

    it('attaches overlay when the container becomes scrollable after mount', async () => {
        const el = makeContainer({ scrollable: false })
        await tick()
        expect(document.querySelector('.overlay-scrollbar')).toBeNull()

        // Асинхронный список наполнился: контейнер стал скроллируемым,
        // MutationObserver обязан перепроверить его и навесить оверлей.
        Object.defineProperty(el, 'scrollHeight', { value: 800, configurable: true })
        el.appendChild(document.createElement('div'))
        await tick()

        const track = el.parentElement.querySelector('.overlay-scrollbar--y')
        expect(track).not.toBeNull()
    })

    it('re-attaches overlay when a detached container returns to the DOM', async () => {
        const el = makeContainer()
        await tick()
        expect(document.querySelector('.overlay-scrollbar')).not.toBeNull()

        el.remove()
        await tick()
        await tick()
        document.body.appendChild(el)
        await tick()

        expect(document.querySelector('.overlay-scrollbar')).not.toBeNull()
    })
})