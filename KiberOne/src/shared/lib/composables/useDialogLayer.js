import { computed, nextTick, onBeforeUnmount, shallowRef, watch } from 'vue'

const layers = shallowRef([])
const topLayer = computed(() => layers.value.at(-1))
export const hasBlockingDialog = computed(() => layers.value.length > 0)
export const activeDialogRoot = computed(() => topLayer.value?.rootRef.value ?? null)
export const getDialogPortalTarget = () =>
    typeof document !== 'undefined' && document.getElementById('app-dialog-host')
        ? '#app-dialog-host'
        : 'body'
let returnFocus = null

export function requestDialogBack() {
    const layer = topLayer.value
    if (!layer) return undefined
    if (layer.closing) return false
    return layer.onBack()
}

function handleEscape(event) {
    if (event.key !== 'Escape' || !topLayer.value) return
    // Let an expanded field handle Escape before its containing dialog.
    if (
        event.target instanceof Element &&
        event.target.closest(
            '.app-select-trigger[aria-expanded="true"], .app-select-dropdown, .date-picker-dropdown.is-open'
        )
    )
        return
    event.preventDefault()
    event.stopImmediatePropagation()
    if (!topLayer.value.closing) topLayer.value.onEscape(event)
}

function removeLayer(layer) {
    layers.value = layers.value.filter((entry) => entry !== layer)
    if (layers.value.length) return
    if (typeof window === 'undefined') return
    window.removeEventListener('keydown', handleEscape, true)
    const target = returnFocus
    returnFocus = null
    nextTick(() => {
        if (!hasBlockingDialog.value && target?.isConnected) target.focus?.({ preventScroll: true })
    })
}

export function useDialogLayer(rootRef, isBlocking, onEscape, onBack) {
    const layer = { rootRef, onEscape, onBack, closing: false }
    const isTop = computed(() => topLayer.value === layer)

    watch(
        isBlocking,
        (blocking) => {
            if (blocking) {
                if (!layers.value.length && typeof window !== 'undefined') {
                    returnFocus = document.activeElement
                    window.addEventListener('keydown', handleEscape, true)
                }
                for (const entry of layers.value) {
                    if (entry.closing && entry.leavingElement?.isConnected) {
                        entry.leavingElement.setAttribute('data-dialog-inactive', '')
                        entry.leavingElement.setAttribute('inert', '')
                    }
                }
                layers.value = [...layers.value, layer]
            } else if (layers.value.includes(layer)) {
                removeLayer(layer)
            }
        },
        { immediate: true, flush: 'sync' }
    )

    onBeforeUnmount(() => {
        if (!layers.value.includes(layer)) return
        const element = rootRef.value
        if (!element?.isConnected || typeof MutationObserver === 'undefined') {
            removeLayer(layer)
            return
        }
        // A Vue leave transition retains the backdrop after the component unmounts.
        layer.closing = true
        layer.leavingElement = element
        element.setAttribute('inert', '')
        element.setAttribute('aria-hidden', 'true')
        const check = () => {
            if (element.isConnected) return
            observer.disconnect()
            removeLayer(layer)
        }
        const observer = new MutationObserver(check)
        observer.observe(document.body, { childList: true, subtree: true })
        queueMicrotask(check)
    })

    return { isTop }
}
