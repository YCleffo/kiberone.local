import { nextTick, onBeforeUnmount, watch } from 'vue'

const FOCUSABLE_SELECTOR = [
    'a[href]',
    'area[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    'summary',
    'iframe',
    'object',
    'embed',
    '[contenteditable="true"]',
    '[tabindex]:not([tabindex="-1"])'
].join(', ')

const getFocusableElements = (container) => {
    if (!container || typeof container.querySelectorAll !== 'function') return []

    return Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).filter((element) => {
        if (element.hasAttribute('disabled')) return false
        if (element.getAttribute('tabindex') === '-1') return false
        if (element.getAttribute('aria-hidden') === 'true') return false
        if (element.hidden) return false
        if (element.closest?.('[hidden], [aria-hidden="true"], [inert]')) return false
        const closedDetails = element.closest?.('details:not([open])')
        if (closedDetails && !closedDetails.querySelector(':scope > summary')?.contains(element)) return false
        return true
    })
}

export const useFocusTrap = (containerRef, isActive, options = {}) => {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return {
            getFocusableElements: () => []
        }
    }

    const restoreFocus = options.restoreFocus !== false
    let previousActiveElement = null
    let isListening = false

    const resolveRef = (value) => {
        if (typeof value === 'function') return value()
        if (value && typeof value === 'object' && 'value' in value) return value.value
        return value
    }

    const resolveActive = () => Boolean(resolveRef(isActive))
    const getContainer = () => resolveRef(containerRef)

    const focusElement = (element) => {
        if (!element || typeof element.focus !== 'function') return false
        try {
            element.focus({ preventScroll: true })
        } catch {
            element.focus()
        }
        return document.activeElement === element
    }

    const handleKeydown = (event) => {
        if (event.key !== 'Tab') return
        const container = getContainer()
        if (!container) return

        const focusables = getFocusableElements(container)
        if (focusables.length === 0) {
            event.preventDefault()
            focusElement(container)
            return
        }

        const first = focusables[0]
        const last = focusables[focusables.length - 1]
        const activeElement = document.activeElement
        const isInside = container.contains(activeElement)

        if (event.shiftKey) {
            if (!isInside || activeElement === first || activeElement === container) {
                event.preventDefault()
                focusElement(last)
            }
            return
        }

        if (!isInside || activeElement === last) {
            event.preventDefault()
            focusElement(first)
        }
    }

    const activate = () => {
        if (isListening) return
        previousActiveElement = document.activeElement
        document.addEventListener('keydown', handleKeydown, true)
        isListening = true

        nextTick(() => {
            if (!resolveActive()) return
            const container = getContainer()
            if (!container) return
            const focusables = getFocusableElements(container)
            const initialFocus =
                typeof options.initialFocus === 'function'
                    ? options.initialFocus(container, focusables)
                    : focusables[0]
            focusElement(initialFocus || container)
        })
    }

    const deactivate = () => {
        if (isListening) {
            document.removeEventListener('keydown', handleKeydown, true)
            isListening = false
        }

        const target = previousActiveElement
        previousActiveElement = null
        if (restoreFocus && target && target.isConnected !== false) {
            focusElement(target)
        }
    }

    watch(
        resolveActive,
        (active, wasActive) => {
            if (active) {
                activate()
            } else if (wasActive !== undefined || isListening) {
                deactivate()
            }
        },
        { immediate: true }
    )

    onBeforeUnmount(() => {
        if (isListening) {
            deactivate()
        }
    })

    return {
        getFocusableElements: () => getFocusableElements(getContainer())
    }
}
