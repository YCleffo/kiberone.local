// Трек закреплён на границе области просмотра. Содержимое прокручивается независимо.
const supportsAnchors = globalThis.CSS?.supports('top: anchor(top)')
let nextAnchor = 0

const SKIP_SELECTOR = '.app-data-table-frame, .scrollbar--hidden'
const MIN_THUMB = 40
// Бегунок не должен становиться «мизерным» на длинных списках:
// не меньше этой доли трека и не меньше MIN_THUMB пикселей.
const MIN_THUMB_RATIO = 0.12

const entries = new Map()
let observer = null

const setVisibility = (entry) => {
    // Полосу нельзя гасить, пока курсор на бегунке: во время перетаскивания
    // указатель захвачен бегунком, и el может получить mouseleave.
    // Видимость = контейнер || трек || drag.
    const visible = entry.hovering || entry.hoveringTrack || entry.dragging || entry.scrolling
    entry.tracks.forEach(({ track }) => track.classList.toggle('overlay-scrollbar--visible', visible))
}

const syncScroll = (entry) => {
    for (const { thumb, horizontal, travel, maximum, animation } of entry.tracks) {
        if (animation) continue
        const value = horizontal ? entry.el.scrollLeft : entry.el.scrollTop
        const offset = Math.max(0, Math.min(1, value / maximum)) * travel
        thumb.style.transform = horizontal ? 'translateX(' + offset + 'px)' : 'translateY(' + offset + 'px)'
    }
}

// В браузерах без CSS Anchor Positioning координаты обновляются при изменении
// размеров и при прокрутке внешнего контейнера, а не при движении содержимого.
const placeTrack = (entry, geometry) => {
    if (supportsAnchors) return
    const { el } = entry
    const { track, horizontal } = geometry
    const parent = track.offsetParent
    const rect = el.getBoundingClientRect()
    const origin = parent?.getBoundingClientRect()
    const scale = el.offsetWidth && rect.width ? rect.width / el.offsetWidth : 1
    const left = (rect.left - (origin?.left || 0)) / scale +
        (parent?.scrollLeft || 0) - (parent?.clientLeft || 0)
    const top = (rect.top - (origin?.top || 0)) / scale +
        (parent?.scrollTop || 0) - (parent?.clientTop || 0)
    track.style.left = left + el.clientLeft + (horizontal ? 0 : el.clientWidth - track.offsetWidth) + 'px'
    track.style.top = top + el.clientTop + (horizontal ? el.clientHeight - track.offsetHeight : 0) + 'px'
    track.style[horizontal ? 'width' : 'height'] = (horizontal ? el.clientWidth : el.clientHeight) + 'px'
}

const removeTrack = (geometry) => {
    geometry.animation?.cancel()
    geometry.track.remove()
}

const makeTrack = (entry, axis) => {
    const track = document.createElement('div')
    track.className = `overlay-scrollbar overlay-scrollbar--${axis}`
    track.addEventListener('mouseenter', () => {
        entry.hoveringTrack = true
        setVisibility(entry)
    })
    track.addEventListener('mouseleave', () => {
        entry.hoveringTrack = false
        setVisibility(entry)
    })
    const thumb = document.createElement('div')
    thumb.className = 'overlay-scrollbar__thumb'
    track.appendChild(thumb)
    if (supportsAnchors) track.style.positionAnchor = entry.anchor
    entry.el.after(track)
    const geometry = { track, thumb, horizontal: axis === 'x' }
    if (typeof ScrollTimeline !== 'undefined' && thumb.animate) {
        const timeline = new ScrollTimeline({ source: entry.el, axis })
        geometry.animation = thumb.animate(
            { transform: ['translate(0)', 'translate(0)'] },
            { timeline, fill: 'both' }
        )
    }
    entry.tracks.push(geometry)
    bindThumbDrag(entry, geometry)
    setVisibility(entry)
    return geometry
}

const syncGeometry = (entry) => {
    const { el } = entry
    if (!el.isConnected || typeof getComputedStyle !== 'function') return
    const { overflowX, overflowY } = getComputedStyle(el)
    const { clientWidth, clientHeight, scrollWidth, scrollHeight } = el
    for (const axis of ['y', 'x']) {
        const horizontal = axis === 'x'
        const size = horizontal ? clientWidth : clientHeight
        const total = horizontal ? scrollWidth : scrollHeight
        const overflow = horizontal ? overflowX : overflowY
        const existing = entry.tracks.find(item => item.horizontal === horizontal)
        if (!size || total <= size + 1 || !/auto|scroll/.test(overflow)) {
            if (existing) {
                removeTrack(existing)
                entry.tracks = entry.tracks.filter(item => item !== existing)
            }
            continue
        }
        const geometry = existing || makeTrack(entry, axis)
        const ratio = Math.max(size / total, MIN_THUMB_RATIO)
        const thumbSize = Math.min(size, Math.max(MIN_THUMB, size * ratio))
        geometry.maximum = total - size
        geometry.thumb.style[horizontal ? 'width' : 'height'] = thumbSize + 'px'
        placeTrack(entry, geometry)
        const travel = Math.max(0, size - thumbSize)
        if (geometry.travel !== travel && geometry.animation) {
            const end = (horizontal ? 'translateX(' : 'translateY(') + travel + 'px)'
            geometry.animation.effect.setKeyframes({ transform: ['translate(0)', end] })
        }
        geometry.travel = travel
    }
    syncScroll(entry)
}

const bindThumbDrag = (entry, geometry) => {
    const { thumb, horizontal } = geometry
    thumb.addEventListener('pointerdown', (event) => {
        event.preventDefault()
        thumb.setPointerCapture?.(event.pointerId)
        entry.dragging = true
        setVisibility(entry)

        const scale = geometry.track.getBoundingClientRect().width / geometry.track.offsetWidth || 1
        const start = horizontal ? event.clientX : event.clientY
        const startScroll = horizontal ? entry.el.scrollLeft : entry.el.scrollTop

        const move = (moveEvent) => {
            const delta = (horizontal ? moveEvent.clientX : moveEvent.clientY) - start
            const ratio = delta / Math.max(1, geometry.travel * scale)
            const position = startScroll + ratio * geometry.maximum
            if (horizontal) entry.el.scrollLeft = position
            else entry.el.scrollTop = position
        }

        const up = () => {
            thumb.removeEventListener('pointermove', move)
            thumb.removeEventListener('pointerup', up)
            thumb.removeEventListener('pointercancel', up)
            entry.dragging = false
            setVisibility(entry)
        }

        thumb.addEventListener('pointermove', move)
        thumb.addEventListener('pointerup', up)
        thumb.addEventListener('pointercancel', up)
    })
}

const detach = (el) => {
    const entry = entries.get(el)
    if (!entry) return
    entries.delete(el)
    entry.tracks.forEach(removeTrack)
    clearTimeout(entry.hideTimer)
    if (supportsAnchors) el.style.anchorName = entry.originalAnchor
    el.removeEventListener('scroll', entry.onScroll)
    el.removeEventListener('mouseenter', entry.onEnter)
    el.removeEventListener('mouseleave', entry.onLeave)
    entry.resizeObserver?.disconnect()
}

const attach = (el) => {
    if (!el || el.nodeType !== 1) return
    if (entries.has(el)) return
    if (el.matches(SKIP_SELECTOR) || el.closest(SKIP_SELECTOR)) return
    if (!el.parentElement) return

    const entry = { el, tracks: [], hovering: false, hoveringTrack: false, dragging: false, scrolling: false }
    entries.set(el, entry)

    if (supportsAnchors) {
        entry.originalAnchor = el.style.anchorName
        entry.anchor = '--scroll-area-' + ++nextAnchor
        el.style.anchorName = entry.anchor
    }
    if (typeof ResizeObserver !== 'undefined') {
        entry.resizeObserver = new ResizeObserver(() => syncGeometry(entry))
        entry.resizeObserver.observe(el)
        observeChildren(entry)
    }

    entry.onScroll = () => {
        syncScroll(entry)
        if (!entry.tracks.length || entry.hovering) return
        if (!entry.scrolling) {
            entry.scrolling = true
            setVisibility(entry)
        }
        clearTimeout(entry.hideTimer)
        entry.hideTimer = setTimeout(() => {
            entry.scrolling = false
            setVisibility(entry)
        }, 600)
    }
    entry.onEnter = () => {
        clearTimeout(entry.hideTimer)
        entry.scrolling = false
        entry.hovering = true
        setVisibility(entry)
    }
    entry.onLeave = () => {
        entry.hovering = false
        setVisibility(entry)
    }
    el.addEventListener('scroll', entry.onScroll, { passive: true })
    el.addEventListener('mouseenter', entry.onEnter)
    el.addEventListener('mouseleave', entry.onLeave)

    syncGeometry(entry)
}

const observeChildren = (entry) => {
    if (!entry.resizeObserver) return
    const children = new Set([...entry.el.children].filter(child => !child.matches('.overlay-scrollbar')))
    for (const child of entry.children || []) {
        if (!children.has(child)) entry.resizeObserver.unobserve(child)
    }
    for (const child of children) {
        if (!entry.children?.has(child)) entry.resizeObserver.observe(child)
    }
    entry.children = children
}

const sweep = (root) => {
    if (root.matches?.('.scrollbar')) attach(root)
    root.querySelectorAll('.scrollbar').forEach(attach)
}

export const initOverlayScrollbars = () => {
    if (observer) return

    if (!supportsAnchors) {
        document.addEventListener('scroll', (event) => {
            for (const entry of entries.values()) {
                if (event.target !== entry.el && event.target.contains?.(entry.el)) {
                    entry.tracks.forEach(track => placeTrack(entry, track))
                }
            }
        }, { capture: true, passive: true })
    }

    observer = new MutationObserver((mutations) => {
        const changed = new Set()
        let hasRemovedNodes = false
        for (const mutation of mutations) {
            if (mutation.type === 'attributes') {
                const el = mutation.target
                if (el.matches('.scrollbar') && !entries.has(el)) attach(el)
                if (entries.has(el)) changed.add(el)
                continue
            }
            const nodes = [...mutation.addedNodes, ...mutation.removedNodes]
            if (nodes.every(node => node.matches?.('.overlay-scrollbar'))) continue
            if (mutation.removedNodes.length) hasRemovedNodes = true
            const container = mutation.target.closest?.('.scrollbar')
            if (container) changed.add(container)
            for (const node of mutation.addedNodes) {
                if (node.nodeType === 1) sweep(node)
            }
        }
        if (hasRemovedNodes) {
            for (const el of entries.keys()) {
                const entry = entries.get(el)
                if (!el.isConnected || entry.tracks.some(({ track }) => track.parentElement !== el.parentElement)) {
                    detach(el)
                    if (el.isConnected) attach(el)
                }
            }
        }
        for (const el of changed) {
            const entry = entries.get(el)
            if (!entry) continue
            if (!el.matches('.scrollbar') || el.closest(SKIP_SELECTOR)) {
                detach(el)
                continue
            }
            observeChildren(entry)
            syncGeometry(entry)
        }
    })
    observer.observe(document.body, {
        childList: true,
        subtree: true,
        attributeFilter: ['class']
    })

    sweep(document)
}