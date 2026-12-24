import { computed, onBeforeUnmount, ref, watch } from 'vue'

const STORAGE_KEY = 'kiberone.typing.pointerGuard.v1'
const pointerEvents = [
    'pointerdown', 'pointerup', 'pointermove', 'pointerover', 'pointerout',
    'mousedown', 'mouseup', 'mousemove', 'mouseover', 'mouseout',
    'click', 'dblclick', 'auxclick', 'contextmenu', 'wheel', 'dragstart', 'selectstart'
]

export function useTypingPointerGuard(typing, sessionEpoch, onEscape) {
    const enabled = ref(false)
    const releasedEpoch = ref(null)
    try {
        enabled.value = localStorage.getItem(STORAGE_KEY) === 'on'
    } catch {
        // The option remains available without browser storage.
    }

    const active = computed(() => enabled.value && typing.value && releasedEpoch.value !== sessionEpoch.value)

    function toggle() {
        enabled.value = !enabled.value
        releasedEpoch.value = null
        try {
            localStorage.setItem(STORAGE_KEY, enabled.value ? 'on' : 'off')
        } catch {
            // Keep the option for the current page.
        }
    }

    function suppressPointer(event) {
        if (event.pointerType === 'touch' || event.sourceCapabilities?.firesTouchEvents) return
        if (event.type === 'click' && event.detail === 0 && !event.pointerType) return
        if (event.cancelable) event.preventDefault()
        event.stopImmediatePropagation()
    }

    function releaseWithEscape(event) {
        if (event.key !== 'Escape' || event.isComposing) return
        event.preventDefault()
        event.stopImmediatePropagation()
        if (onEscape) onEscape()
        else releasedEpoch.value = sessionEpoch.value
    }

    const listenerOptions = { capture: true, passive: false }

    function deactivate() {
        pointerEvents.forEach(type => window.removeEventListener(type, suppressPointer, listenerOptions))
        window.removeEventListener('keydown', releaseWithEscape, true)
        document.body.classList.remove('typing-pointer-guard')
    }

    watch(active, locked => {
        if (locked) {
            pointerEvents.forEach(type => window.addEventListener(type, suppressPointer, listenerOptions))
            window.addEventListener('keydown', releaseWithEscape, true)
            document.body.classList.add('typing-pointer-guard')
        } else {
            deactivate()
        }
    }, { flush: 'sync', immediate: true })

    onBeforeUnmount(deactivate)
    return { enabled, active, toggle }
}
