import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import {
    buildMessageLayout,
    captureMessageAnchor,
    restoreMessageAnchor,
    rowIndexAtOffset,
    visibleMessageRange
} from '@/features/chat/lib/virtualMessageLayout.js'

const DEFAULT_VIEWPORT_HEIGHT = 720

export function useVirtualMessageWindow({ rows, rootRef, contentRef, chatId, shouldPin }) {
    const heights = shallowRef(new Map())
    const width = ref(720)
    const layout = computed(() => buildMessageLayout(rows.value, heights.value, width.value))
    const viewport = shallowRef({
        offset: Math.max(0, layout.value.totalHeight - DEFAULT_VIEWPORT_HEIGHT),
        height: DEFAULT_VIEWPORT_HEIGHT
    })
    const range = computed(() => visibleMessageRange(layout.value, viewport.value.offset, viewport.value.height))
    const visibleRows = computed(() => layout.value.rows.slice(range.value.start, range.value.end))

    const elements = new Map()
    let rowObserver
    let viewportObserver
    let positionVersion = 0
    let positionPending = false
    let programmaticTop = null
    let scrollAnchor = null
    let viewportTop = null
    let disposed = false

    const viewportScale = (root) => root?.currentCSSZoom ||
        (root?.offsetHeight ? root.getBoundingClientRect().height / root.offsetHeight : 1) || 1

    const contentOrigin = (root) => {
        const content = contentRef.value
        if (!content) return 0
        return (content.getBoundingClientRect().top - root.getBoundingClientRect().top) /
            viewportScale(root) + root.scrollTop - root.clientTop
    }

    const visibleHeight = () => rootRef.value?.clientHeight
        ? rootRef.value.clientHeight
        : viewport.value.height

    const readViewport = () => {
        const root = rootRef.value
        if (!root || positionPending) return
        const height = visibleHeight()
        const offset = Math.max(0, root.scrollTop - contentOrigin(root))
        if (height !== viewport.value.height || offset !== viewport.value.offset) {
            viewport.value = { height, offset }
        }
    }

    const positionWindow = (offset, { end = false } = {}) => {
        const version = ++positionVersion
        positionPending = true
        const height = visibleHeight()
        const maxOffset = Math.max(0, layout.value.totalHeight - height)
        const target = end ? maxOffset : Math.min(Math.max(0, offset), maxOffset)
        if (end || target !== offset) scrollAnchor = null
        // Render the target window in the same update as the new spacer sizes.
        viewport.value = { offset: target, height }

        return nextTick(() => {
            if (disposed || version !== positionVersion) return
            positionPending = false
            const root = rootRef.value
            if (!root) return
            root.scrollTop = end ? root.scrollHeight : contentOrigin(root) + target
            programmaticTop = root.scrollTop
            readViewport()
        })
    }

    const syncScroll = () => {
        const root = rootRef.value
        const programmatic = Boolean(root && programmaticTop !== null &&
            Math.abs(root.scrollTop - programmaticTop) < 1)
        if (!programmatic && positionPending) {
            // An actual user scroll takes precedence over a queued correction.
            positionVersion++
            positionPending = false
        }
        programmaticTop = null
        readViewport()
        if (!programmatic) scrollAnchor = null
        return programmatic
    }

    const measure = (entries) => {
        const nextHeights = new Map(heights.value)
        let changed = false
        for (const { element, key, height } of entries) {
            if (elements.get(key) !== element || height <= 0 ||
                Math.abs((nextHeights.get(key) || 0) - height) < 0.5) continue
            nextHeights.set(key, height)
            changed = true
        }
        if (changed) heights.value = nextHeights
    }

    const measureMountedRows = () => {
        measure(Array.from(elements, ([key, element]) => ({
            key, element, height: element.getBoundingClientRect().height / viewportScale(rootRef.value)
        })))
    }

    const resizeViewport = () => {
        const root = rootRef.value
        if (!root) return
        const top = root.getBoundingClientRect().top / viewportScale(root)
        const topDelta = viewportTop === null ? 0 : top - viewportTop
        viewportTop = top
        const measuredWidth = root.clientWidth
        const changedWidth = measuredWidth > 0 && measuredWidth !== width.value
        if (changedWidth) {
            width.value = measuredWidth
            heights.value = new Map()
            // Mounted rows have already been laid out at the new width.
            measureMountedRows()
        }
        const height = visibleHeight()
        if (height !== viewport.value.height) {
            const offset = viewport.value.offset
            viewport.value = { ...viewport.value, height }
            if (!changedWidth) {
                if (shouldPin()) void positionWindow(0, { end: true })
                else if (Math.abs(topDelta) >= 0.5) {
                    scrollAnchor = null
                    void positionWindow(offset + topDelta)
                }
            }
        }
        readViewport()
    }

    const measureDirective = {
        mounted(element, binding) {
            elements.set(binding.value, element)
            rowObserver?.observe(element)
            if (!rowObserver) void nextTick(measureMountedRows)
        },
        unmounted(element, binding) {
            if (elements.get(binding.value) === element) elements.delete(binding.value)
            rowObserver?.unobserve(element)
        }
    }

    watch(rows, (nextRows) => {
        const validKeys = new Set(nextRows.map((row) => row.key))
        if ([...heights.value.keys()].some((key) => !validKeys.has(key))) {
            heights.value = new Map([...heights.value].filter(([key]) => validKeys.has(key)))
        }
    })

    watch(layout, (next, previous) => {
        if (!rootRef.value) return
        const offset = viewport.value.offset
        // Keep the same anchor across all measurements caused by a prepend.
        // Otherwise the newly mounted preceding row can become the next anchor
        // and move the original visible message when its estimate is corrected.
        const pinned = shouldPin()
        if (pinned) scrollAnchor = null
        const previousIndex = previous.indexes.get(scrollAnchor?.key)
        const anchor = previousIndex === undefined
            ? captureMessageAnchor(previous, offset)
            : { ...scrollAnchor, index: previousIndex }
        const nextOffset = restoreMessageAnchor(anchor, previous, next, offset)
        scrollAnchor = next.indexes.has(anchor?.key) ? anchor : captureMessageAnchor(next, nextOffset)
        void positionWindow(nextOffset, { end: pinned })
    })

    watch(chatId, () => {
        positionVersion++
        positionPending = false
        programmaticTop = null
        scrollAnchor = null
        heights.value = new Map()
        viewport.value = { ...viewport.value, offset: 0 }
    }, { flush: 'sync' })

    onMounted(() => {
        if (typeof ResizeObserver !== 'undefined') {
            rowObserver = new ResizeObserver((entries) => {
                measure(entries.map((entry) => ({
                    element: entry.target,
                    key: entry.target.dataset.virtualRowKey,
                    height: entry.borderBoxSize?.[0]?.blockSize ??
                        entry.target.getBoundingClientRect().height / viewportScale(rootRef.value)
                })))
            })
            for (const element of elements.values()) rowObserver.observe(element)
            viewportObserver = new ResizeObserver(resizeViewport)
            if (rootRef.value) viewportObserver.observe(rootRef.value)
        }
        window.addEventListener('resize', resizeViewport, { passive: true })
        resizeViewport()
        measureMountedRows()
        if (shouldPin()) void positionWindow(0, { end: true })
    })

    onBeforeUnmount(() => {
        disposed = true
        positionVersion++
        viewportObserver?.disconnect()
        rowObserver?.disconnect()
        window.removeEventListener('resize', resizeViewport)
        elements.clear()
    })

    const scrollToRow = async (key) => {
        const index = layout.value.indexes.get(key)
        if (index === undefined) return null
        scrollAnchor = null
        const height = layout.value.offsets[index + 1] - layout.value.offsets[index]
        await positionWindow(layout.value.offsets[index] - (viewport.value.height - height) / 2)
        const element = elements.get(key)
        const root = rootRef.value
        if (!element || !root) return null
        // Correct the estimate after Vue mounts the actual message, including media.
        measureMountedRows()
        await nextTick()
        const actual = elements.get(key)
        if (!actual) return null
        const rect = actual.getBoundingClientRect()
        const rootRect = root.getBoundingClientRect()
        const delta = (rect.top + rect.height / 2 - rootRect.top) / viewportScale(root) - visibleHeight() / 2
        if (Math.abs(delta) > 1) {
            scrollAnchor = null
            await positionWindow(root.scrollTop - contentOrigin(root) + delta)
        }
        return elements.get(key) || null
    }

    const visibleDate = computed(() => {
        const index = rowIndexAtOffset(layout.value, viewport.value.offset + 80)
        return layout.value.rows[index]?.label || ''
    })

    return {
        layout, range, visibleRows, visibleDate, measureDirective, syncScroll,
        scrollToEnd: () => positionWindow(0, { end: true }), scrollToRow,
        measureMountedRows
    }
}
