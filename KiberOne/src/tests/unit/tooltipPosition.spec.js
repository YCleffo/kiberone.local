import { afterEach, describe, expect, it, vi } from 'vitest'
import { nextTick, ref } from 'vue'
import { mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import AppPointerTooltip from '@/shared/ui/feedback/messaging/AppPointerTooltip.vue'
import AppTooltip from '@/shared/ui/feedback/messaging/AppTooltip.vue'
import { getPointerTooltipPosition, usePointerTooltipPosition } from '@/shared/lib/tooltipPosition.js'

describe('pointer tooltip positioning', () => {
    afterEach(() => {
        document.documentElement.style.removeProperty('--ui-scale')
    })

    it('switches adjacent hints immediately using the same tooltip surface', async () => {
        const router = createRouter({ history: createMemoryHistory(), routes: [] })
        const wrapper = mount({
            components: { AppPointerTooltip },
            template: '<div><a hint-u="First">A</a><a hint-u="Second">B</a><span>Outside</span><AppPointerTooltip /></div>'
        }, { attachTo: document.body, global: { plugins: [router] } })
        try {
            const links = wrapper.findAll('a')
            await links[0].trigger('pointerover', { clientX: 100, clientY: 100 })
            const tooltip = document.body.querySelector('.app-pointer-tooltip')
            expect(tooltip?.textContent.trim()).toBe('First')
            await links[1].trigger('pointerover', { clientX: 150, clientY: 100 })
            expect(document.body.querySelector('.app-pointer-tooltip')).toBe(tooltip)
            expect(tooltip.textContent.trim()).toBe('Second')
            await wrapper.get('span').trigger('pointerover')
            expect(document.body.querySelector('.app-pointer-tooltip')).toBeNull()
        } finally {
            wrapper.unmount()
        }
    })

    it('prefers app hints, suppresses the native title and restores it on exit', async () => {
        const router = createRouter({ history: createMemoryHistory(), routes: [] })
        const wrapper = mount({
            components: { AppPointerTooltip },
            template: '<div class="dropdown__open"><button hint-u="Правка" title="Изменить"><span>✎</span></button><button aria-label="Закрыть">×</button><AppPointerTooltip /></div>'
        }, { attachTo: document.body, global: { plugins: [router] } })
        try {
            const [edit, close] = wrapper.findAll('button')
            await edit.get('span').trigger('pointerover')
            expect(document.body.querySelector('.app-pointer-tooltip')?.textContent.trim()).toBe('Правка')
            expect(edit.attributes('title')).toBeUndefined()
            await close.trigger('pointerover')
            expect(edit.attributes('title')).toBe('Изменить')
            expect(document.body.querySelector('.app-pointer-tooltip')?.textContent.trim()).toBe('Закрыть')
            await close.trigger('pointerout')
            expect(document.body.querySelector('.app-pointer-tooltip')).toBeNull()
        } finally {
            wrapper.unmount()
        }
    })

    it('shows and removes an explicit tooltip without timers', async () => {
        const wrapper = mount(AppTooltip, {
            props: { text: 'Hint' },
            slots: { default: '<span style="cursor: help">?</span>' },
            attachTo: document.body
        })
        try {
            await wrapper.trigger('mouseenter', { clientX: 50, clientY: 50 })
            expect(document.body.querySelector('.app-tooltip')?.textContent.trim()).toBe('Hint')
            const positioner = document.body.querySelector('.app-tooltip-positioner')
            const initialPosition = positioner.style.transform
            await wrapper.get('span').trigger('mousemove', { clientX: 50, clientY: 50 })
            expect(positioner.style.transform).toBe(initialPosition)
            await wrapper.trigger('mouseleave')
            await nextTick()
            expect(document.body.querySelector('.app-tooltip')).toBeNull()
        } finally {
            wrapper.unmount()
        }
    })

    it('follows pointer movement with the same offset', () => {
        document.documentElement.style.setProperty('--ui-scale', '1')
        const element = { offsetWidth: 100, offsetHeight: 30 }
        const first = getPointerTooltipPosition({ clientX: 200, clientY: 100 }, element)
        const second = getPointerTooltipPosition({ clientX: 220, clientY: 110 }, element)
        expect(first).toEqual({ x: 210, y: 110 })
        expect(second.x - first.x).toBe(20)
        expect(second.y - first.y).toBe(10)
    })

    it('uses the left or top side only when the preferred side has insufficient space', () => {
        const viewport = { zoom: 1, width: 400, height: 300 }
        const size = { offsetWidth: 100, offsetHeight: 30 }
        expect(getPointerTooltipPosition({ clientX: 5, clientY: 5 }, size, viewport)).toEqual({ x: 15, y: 15 })
        expect(getPointerTooltipPosition({ clientX: 395, clientY: 5 }, size, viewport)).toEqual({ x: 285, y: 15 })
        expect(getPointerTooltipPosition({ clientX: 5, clientY: 295 }, size, viewport)).toEqual({ x: 15, y: 255 })
        expect(getPointerTooltipPosition({ clientX: 395, clientY: 295 }, size, viewport)).toEqual({ x: 285, y: 255 })
    })

    it('flips beside the pointer at the viewport edges and accounts for UI scale', () => {
        document.documentElement.style.setProperty('--ui-scale', '1.25')
        const element = { offsetWidth: 100, offsetHeight: 30 }
        const point = { clientX: window.innerWidth - 3, clientY: window.innerHeight - 3 }
        const position = getPointerTooltipPosition(point, element)
        expect(position.x + element.offsetWidth).toBeLessThan(point.clientX / 1.25)
        expect(position.y + element.offsetHeight).toBeLessThan(point.clientY / 1.25)
        expect(position.x).toBeGreaterThanOrEqual(8)
        expect(position.y).toBeGreaterThanOrEqual(8)
    })

    it('keeps the same offset for all cursor styles at any interface scale', () => {
        const size = { offsetWidth: 100, offsetHeight: 30 }
        for (const cursor of ['help', 'not-allowed', 'progress', 'wait', 'copy']) {
            const viewport = { zoom: 1.25, width: 800, height: 600 }
            const point = { clientX: 250, clientY: 250, cursor }
            const position = getPointerTooltipPosition(point, size, viewport)
            expect(position.x * viewport.zoom - point.clientX).toBeCloseTo(12.5)
            expect(position.y * viewport.zoom - point.clientY).toBeCloseTo(12.5)
        }
        const edge = getPointerTooltipPosition(
            { clientX: 395, clientY: 295, cursor: 'help' },
            size,
            { zoom: 1, width: 400, height: 300 }
        )
        expect(edge).toEqual({ x: 285, y: 255 })
    })

    it('updates the positioner independently of the surface opacity during movement', () => {
        document.documentElement.style.setProperty('--ui-scale', '1')
        const width = vi.spyOn(HTMLElement.prototype, 'offsetWidth', 'get').mockReturnValue(100)
        const height = vi.spyOn(HTMLElement.prototype, 'offsetHeight', 'get').mockReturnValue(30)
        const wrapper = mount({
            setup() {
                const tooltip = ref(null)
                const { move } = usePointerTooltipPosition(tooltip)
                return { tooltip, move }
            },
            template: '<div><div ref="tooltip" class="tooltip-surface" style="opacity: 0.5">Tooltip</div></div>'
        })
        try {
            const surface = wrapper.get('.tooltip-surface').element
            width.mockClear()
            height.mockClear()
            wrapper.vm.move({ clientX: 200, clientY: 100 })
            wrapper.vm.move({ clientX: 230, clientY: 120 })
            expect(wrapper.element.style.transform).toBe('translate3d(240px, 130px, 0)')
            expect(surface.style.transform).toBe('')
            expect(surface.style.opacity).toBe('0.5')
            expect(width).not.toHaveBeenCalled()
            expect(height).not.toHaveBeenCalled()
        } finally {
            wrapper.unmount()
            width.mockRestore()
            height.mockRestore()
        }
    })
})
