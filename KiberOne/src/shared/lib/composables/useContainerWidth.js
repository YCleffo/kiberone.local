import { onBeforeUnmount, ref, watch } from 'vue'

// Для компонентов, которым нужно выбирать разметку или маршрут в JS.
export function useContainerWidth() {
    const container = ref(null)
    const width = ref(0)
    let observer

    watch(container, (el) => {
        observer?.disconnect()
        if (!el) return
        width.value = el.clientWidth
        if (typeof ResizeObserver === 'undefined') return
        observer = new ResizeObserver(([entry]) => {
            width.value = entry.contentRect.width
        })
        observer.observe(el)
    }, { flush: 'post' })

    onBeforeUnmount(() => observer?.disconnect())
    return { container, width }
}
