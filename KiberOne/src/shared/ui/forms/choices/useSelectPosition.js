import { ref, onScopeDispose } from 'vue'
import { getUiScale } from '@/shared/lib/uiScale.js'

export function useSelectPosition({ props, isOpen, triggerRef, dropdownRef, rootRef, close }) {
    const dropdownStyle = ref({})
    let positionRafId = 0
    let positionListenersBound = false

    function clamp(value, minValue, maxValue) {
        return Math.max(minValue, Math.min(maxValue, value))
    }

    function scheduleDropdownReposition() {
        if (!isOpen.value) return
        if (typeof window === 'undefined') return
        if (positionRafId) cancelAnimationFrame(positionRafId)
        positionRafId = requestAnimationFrame(() => {
            positionRafId = 0
            updateDropdownPosition()
        })
    }

    function updateDropdownPosition() {
        if (!isOpen.value) return
        if (typeof window === 'undefined') return
        const trigger = triggerRef.value
        const dropdown = dropdownRef.value
        if (!(trigger instanceof HTMLElement) || !(dropdown instanceof HTMLElement)) return

        const zoom = getUiScale()
        const triggerRect = trigger.getBoundingClientRect()
        const triggerLeft = triggerRect.left / zoom
        const triggerTop = triggerRect.top / zoom
        const triggerBottom = triggerRect.bottom / zoom
        const triggerWidth = triggerRect.width / zoom
        const viewportWidth = (window.innerWidth || document.documentElement.clientWidth) / zoom
        const viewportHeight = (window.innerHeight || document.documentElement.clientHeight) / zoom
        const gap = 8
        const offset = Math.max(0, Math.floor(Number(props.dropdownOffset || 0)))
        const dropdownHeight = Math.max(
            42,
            Math.ceil((dropdown.getBoundingClientRect().height || 0) / zoom)
        )
        const width = props.compact
            ? Math.max(Math.ceil(triggerWidth), 240)
            : Math.max(Math.ceil(triggerWidth), Math.ceil(Number(props.minWidth || 0)))
        const alignedLeft = props.compact ? triggerRect.right / zoom - width : triggerLeft
        const left = clamp(Math.ceil(alignedLeft), gap, Math.max(gap, viewportWidth - width - gap))
        const spaceBelow = viewportHeight - triggerBottom - gap
        const spaceAbove = triggerTop - gap
        const placeAbove =
            props.openUp ||
            (!props.openUp && spaceBelow < Math.min(220, dropdownHeight) && spaceAbove > spaceBelow)
        let top = placeAbove
            ? Math.floor(triggerTop - dropdownHeight - offset)
            : Math.floor(triggerBottom + offset)
        if (top + dropdownHeight > viewportHeight - gap) {
            top = Math.max(gap, viewportHeight - dropdownHeight - gap)
        }
        if (top < gap) top = gap

        dropdownStyle.value = {
            top: `${top}px`,
            left: `${left}px`,
            width: `${width}px`
        }
    }

    function isNodeWithinSelect(node) {
        if (!(node instanceof Node)) return false
        const root = rootRef.value
        if (root instanceof HTMLElement && root.contains(node)) return true
        const dropdown = dropdownRef.value
        if (dropdown instanceof HTMLElement && dropdown.contains(node)) return true
        return false
    }

    function onGlobalScroll(event) {
        if (!isOpen.value) return
        if (isNodeWithinSelect(event?.target)) return
        close()
    }

    function onGlobalWheel(event) {
        if (!isOpen.value) return
        if (isNodeWithinSelect(event?.target)) return
        close()
    }

    function bindPositionListeners() {
        if (positionListenersBound) return
        if (typeof window === 'undefined') return
        window.addEventListener('resize', scheduleDropdownReposition)
        window.addEventListener('scroll', onGlobalScroll, true)
        window.addEventListener('wheel', onGlobalWheel, true)
        positionListenersBound = true
    }

    function unbindPositionListeners() {
        if (positionRafId) {
            cancelAnimationFrame(positionRafId)
            positionRafId = 0
        }
        if (!positionListenersBound) return
        if (typeof window === 'undefined') return
        window.removeEventListener('resize', scheduleDropdownReposition)
        window.removeEventListener('scroll', onGlobalScroll, true)
        window.removeEventListener('wheel', onGlobalWheel, true)
        positionListenersBound = false
    }

    onScopeDispose(unbindPositionListeners)
    return {
        dropdownStyle,
        scheduleDropdownReposition,
        updateDropdownPosition,
        bindPositionListeners,
        unbindPositionListeners
    }
}
