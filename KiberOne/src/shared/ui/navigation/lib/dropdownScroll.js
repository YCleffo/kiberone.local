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
    if (!dropdownElement || !container) return

    setTimeout(() => {
        const dropdownRect = dropdownElement.getBoundingClientRect()
        const containerRect = container.getBoundingClientRect()
        const viewportHeight = container.clientHeight || containerRect.height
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

        const maxScrollTop = Math.max(0, container.scrollHeight - viewportHeight)
        const targetTop = Math.min(maxScrollTop, Math.max(0, container.scrollTop + delta))
        if (Math.abs(targetTop - container.scrollTop) < 1) return

        container.scrollTo({
            top: targetTop,
            behavior: 'smooth'
        })
    }, 50)
}
