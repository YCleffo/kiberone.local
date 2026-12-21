import { afterEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'
import { getPointerTooltipPosition, getTooltipShowDelay, usePointerTooltipPosition } from '@/shared/lib/tooltipPosition.js'

describe('pointer tooltip positioning', () => {
    afterEach(() => {
        document.documentElement.style.removeProperty('--ui-scale')
        document.documentElement.style.removeProperty('--tooltip-show-delay')
    })

    it('uses the shared short hover delay', () => {
        document.documentElement.style.setProperty('--tooltip-show-delay', '100ms')
        expect(getTooltipShowDelay()).toBe(100)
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

    it('reserves horizontal space for decorated native cursors independently of interface zoom', () => {
        const size = { offsetWidth: 100, offsetHeight: 30 }
        for (const cursor of ['help', 'not-allowed', 'progress', 'wait', 'copy']) {
            const viewport = { zoom: 1.25, width: 800, height: 600 }
            const point = { clientX: 250, clientY: 250, cursor }
            const position = getPointerTooltipPosition(point, size, viewport)
            expect(position.x * viewport.zoom - point.clientX).toBeCloseTo(32)
            expect(position.y * viewport.zoom - point.clientY).toBeCloseTo(12.5)
        }
        const edge = getPointerTooltipPosition(
            { clientX: 395, clientY: 295, cursor: 'help' },
            size,
            { zoom: 1, width: 400, height: 300 }
        )
        expect(edge).toEqual({ x: 263, y: 255 })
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
