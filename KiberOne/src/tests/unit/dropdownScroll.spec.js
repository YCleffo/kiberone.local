import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import {
    scrollDropdownIntoView,
    DEFAULT_MOBILE_DROPDOWN_HEIGHT
} from '@/shared/ui/navigation/lib/dropdownScroll.js'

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

    it('does not scroll when the dropdown already fits in view', () => {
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

        expect(scrollTo).not.toHaveBeenCalled()
    })

    it('scrolls smoothly only by the needed amount when dropdown overflows bottom', () => {
        const scrollTo = vi.fn()
        const container = {
            scrollTop: 500,
            scrollHeight: 1000,
            getBoundingClientRect: () => ({ top: 0, height: 300 }),
            scrollTo
        }

        const dropdown = {
            getBoundingClientRect: () => ({ top: 100 })
        }

        scrollDropdownIntoView(dropdown, container, 250, 6)
        vi.advanceTimersByTime(60)

        expect(scrollTo).toHaveBeenCalledWith({
            top: 556,
            behavior: 'smooth'
        })
    })

    it('scrolls the root element of a mobile list component', () => {
        const scrollTo = vi.fn()
        const component = {
            $el: {
                scrollTop: 100,
                scrollHeight: 1000,
                getBoundingClientRect: () => ({ top: 0, height: 300 }),
                scrollTo
            }
        }
        const dropdown = { getBoundingClientRect: () => ({ top: 200 }) }

        scrollDropdownIntoView(dropdown, component, 250, 6)
        vi.advanceTimersByTime(60)

        expect(scrollTo).toHaveBeenCalledWith({ top: 256, behavior: 'smooth' })
    })

    it('scrolls smoothly down by the required delta when possible', () => {
        const scrollTo = vi.fn()
        const container = {
            scrollTop: 100,
            scrollHeight: 1000,
            getBoundingClientRect: () => ({ top: 0, height: 400 }),
            scrollTo
        }

        const dropdown = {
            getBoundingClientRect: () => ({ top: 200 })
        }

        scrollDropdownIntoView(dropdown, container, 250, 6)
        vi.advanceTimersByTime(60)

        expect(scrollTo).toHaveBeenCalledWith({
            top: 156,
            behavior: 'smooth'
        })
    })
})
