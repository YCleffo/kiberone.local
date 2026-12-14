import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { scrollDropdownIntoView, DEFAULT_MOBILE_DROPDOWN_HEIGHT } from '@/shared/ui/navigation/lib/dropdownScroll.js'

describe('dropdownScroll utility', () => {
    beforeEach(() => {
        vi.useFakeTimers()
    })

    afterEach(() => {
        vi.restoreAllMocks()
    })

    it('has default mobile dropdown height of 465', () => {
        expect(DEFAULT_MOBILE_DROPDOWN_HEIGHT).toBe(465)
    })

    it('does nothing if element or container is missing', () => {
        expect(() => scrollDropdownIntoView(null, null)).not.toThrow()
        expect(() => scrollDropdownIntoView(document.createElement('div'), null)).not.toThrow()
    })

    it('scrolls container to target position', () => {
        const scrollTo = vi.fn()
        const container = {
            scrollTop: 100,
            scrollHeight: 1000,
            getBoundingClientRect: () => ({ top: 50, height: 400 }),
            scrollTo
        }

        const dropdown = {
            getBoundingClientRect: () => ({ top: 120 })
        }

        scrollDropdownIntoView(dropdown, container, 300, 6)
        vi.advanceTimersByTime(60)

        // newScrollTop = 100 + (120 - 50) - 6 = 164
        expect(scrollTo).toHaveBeenCalledWith({
            top: 164,
            behavior: 'smooth'
        })
    })

    it('clamps scroll to bottom if dropdown would exceed scrollHeight', () => {
        const scrollTo = vi.fn()
        const container = {
            scrollTop: 500,
            scrollHeight: 800,
            getBoundingClientRect: () => ({ top: 0, height: 300 }),
            scrollTo
        }

        const dropdown = {
            getBoundingClientRect: () => ({ top: 100 })
        }

        // newScrollTop = 500 + 100 - 6 = 594. 594 + 300 = 894 > 800
        scrollDropdownIntoView(dropdown, container, 300, 6)
        vi.advanceTimersByTime(60)

        // Should clamp to scrollHeight - containerRect.height = 800 - 300 = 500
        expect(scrollTo).toHaveBeenCalledWith({
            top: 500,
            behavior: 'smooth'
        })
    })
})
