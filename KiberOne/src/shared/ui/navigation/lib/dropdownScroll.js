export const DEFAULT_MOBILE_DROPDOWN_HEIGHT = 465

/**
 * Scrolls the container smoothly so that the opened dropdown element stays in view.
 *
 * @param {HTMLElement|null} dropdownElement - The element inside or representing the dropdown.
 * @param {HTMLElement|null} container - The scrollable parent container.
 * @param {number} [dropdownHeight=465] - Expected height of the expanded dropdown content.
 * @param {number} [offset=6] - Top margin offset in pixels.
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

        const newScrollTop = container.scrollTop + (dropdownRect.top - containerRect.top) - offset

        container.scrollTo({
            top: newScrollTop,
            behavior: 'smooth'
        })

        const dropdownBottomPosition = newScrollTop + dropdownHeight
        if (dropdownBottomPosition > container.scrollHeight) {
            container.scrollTo({
                top: container.scrollHeight - containerRect.height,
                behavior: 'smooth'
            })
        }
    }, 50)
}
