import { getAppTransitionDuration, getMotionScrollBehavior } from '@/shared/lib/motion.js'

export const DEFAULT_MOBILE_DROPDOWN_HEIGHT = 465

/**
 * Scrolls the container smoothly only as much as needed to keep the opened dropdown in view.
 *
 * @param {HTMLElement|null} dropdownElement - The element inside or representing the dropdown.
 * @param {HTMLElement|null} container - The scrollable parent container.
 * @param {number} [dropdownHeight=465] - Expected height of the expanded dropdown content.
 * @param {number} [offset=6] - Top/bottom margin offset in pixels.
 */
export function scrollDropdownIntoView(
    dropdownElement,
    container,
    dropdownHeight = DEFAULT_MOBILE_DROPDOWN_HEIGHT,
    offset = 6
) {
    const scrollElement = container?.$el || container
    if (!dropdownElement || !scrollElement?.getBoundingClientRect) return

    setTimeout(() => {
        const dropdownRect = dropdownElement.getBoundingClientRect()
        const containerRect = scrollElement.getBoundingClientRect()
        const viewportHeight = scrollElement.clientHeight || containerRect.height
        const elementTop = dropdownRect.top - containerRect.top
        const elementBottom = elementTop + dropdownHeight

        let delta = 0
        if (dropdownHeight > viewportHeight - offset * 2) {
            delta = elementTop - offset
        } else if (elementTop < offset) {
            delta = elementTop - offset
        } else if (elementBottom > viewportHeight - offset) {
            delta = elementBottom - (viewportHeight - offset)
        }

        if (Math.abs(delta) < 1) return

        const maxScrollTop = Math.max(0, scrollElement.scrollHeight - viewportHeight)
        const targetTop = Math.min(maxScrollTop, Math.max(0, scrollElement.scrollTop + delta))
        if (Math.abs(targetTop - scrollElement.scrollTop) < 1) return

        scrollElement.scrollTo({
            top: targetTop,
            behavior: getMotionScrollBehavior()
        })
    }, getAppTransitionDuration(1 / 6))
}
