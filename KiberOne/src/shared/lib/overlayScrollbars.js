/**
 * Оверлейные скроллбары.
 *
 * Нативные полосы прокрутки скрыты глобально (layout.css), поэтому не могут
 * отодвигать интерфейс. Для каждого контейнера со скроллом (.scrollbar)
 * навешивается тонкая полоска-оверлей: трек кладётся ВНУТРЬ контейнера и
 * прижат его видимому краю (layout не занимает), виден при наведении курсора
 * и во время перетаскивания бегунка, без кнопок-стрелок. Бегунок тянется мышью.
 */
const ATTACH_FLAG = '__kiberOverlayScrollbar'
// Vue навешивает оверлеи только по классу .scrollbar, поэтому формы-контролы
// сюда не попадают и пропускать их не нужно; бекенд-порт сканирует весь DOM
// и пропускает формы своим списком — расхождение списков намеренное.
const SKIP_SELECTOR = '.app-data-table-frame, .scrollbar--hidden'
const TRACK_SIZE = 6
const EDGE_INSET = 0
const MIN_THUMB = 40
// Бегунок не должен становиться «мизерным» на длинных списках:
// не меньше этой доли трека и не меньше MIN_THUMB пикселей.
const MIN_THUMB_RATIO = 0.12

const entries = new Map()
let observer = null
let windowBound = false

const isScrollable = (el, axis) => {
    const style = getComputedStyle(el)
    const overflow = axis === 'y' ? style.overflowY : style.overflowX
    if (!/(auto|scroll)/.test(overflow)) return false
    return axis === 'y'
        ? el.scrollHeight > el.clientHeight + 1
        : el.scrollWidth > el.clientWidth + 1
}

const setVisibility = (entry) => {
    // Полосу нельзя гасить, пока курсор на бегунке: во время перетаскивания
    // указатель захвачен бегунком, и el может получить mouseleave.
    // Видимость = контейнер || трек || drag.
    const visible = entry.hovering || entry.hoveringTrack || entry.dragging
    entry.tracks.forEach((track) => track.classList.toggle('overlay-scrollbar--visible', visible))
}

// Треки живут внутри скролл-контейнера, поэтому их координаты заданы в системе
// координат контента (containing block = padding box контейнера): чтобы полоса
// оставалась прижатой к видимому краю, к смещению прибавляется текущий скролл.
const syncGeometry = (entry, axis) => {
    const track = axis === 'y' ? entry.trackY : entry.trackX
    const thumb = axis === 'y' ? entry.thumbY : entry.thumbX
    const el = entry.el
    if (!track || !thumb || !track.isConnected || !el.isConnected) return

    if (axis === 'y') {
        const trackHeight = Math.max(0, el.clientHeight - EDGE_INSET * 2)
        track.style.top = `${el.scrollTop + EDGE_INSET}px`
        track.style.left = `${el.scrollLeft + el.clientWidth - TRACK_SIZE - EDGE_INSET}px`
        track.style.height = `${trackHeight}px`

        const ratio = Math.max(el.clientHeight / Math.max(1, el.scrollHeight), MIN_THUMB_RATIO)
        const thumbHeight = Math.max(MIN_THUMB, trackHeight * ratio)
        thumb.style.height = `${thumbHeight}px`
        entry.geomY = { trackHeight, thumbHeight }
    } else {
        const trackWidth = Math.max(0, el.clientWidth - EDGE_INSET * 2)
        track.style.left = `${el.scrollLeft + EDGE_INSET}px`
        track.style.top = `${el.scrollTop + el.clientHeight - TRACK_SIZE - EDGE_INSET}px`
        track.style.width = `${trackWidth}px`

        const ratio = Math.max(el.clientWidth / Math.max(1, el.scrollWidth), MIN_THUMB_RATIO)
        const thumbWidth = Math.max(MIN_THUMB, trackWidth * ratio)
        thumb.style.width = `${thumbWidth}px`
        entry.geomX = { trackWidth, thumbWidth }
    }
}

const placeThumb = (entry, axis) => {
    const thumb = axis === 'y' ? entry.thumbY : entry.thumbX
    const geom = axis === 'y' ? entry.geomY : entry.geomX
    const el = entry.el
    if (!thumb || !geom) return

    if (axis === 'y') {
        const progress = el.scrollTop / Math.max(1, el.scrollHeight - el.clientHeight)
        thumb.style.top = `${Math.max(0, Math.min(1, progress)) * (geom.trackHeight - geom.thumbHeight)}px`
    } else {
        const progress = el.scrollLeft / Math.max(1, el.scrollWidth - el.clientWidth)
        thumb.style.left = `${Math.max(0, Math.min(1, progress)) * (geom.trackWidth - geom.thumbWidth)}px`
    }
}

const syncAll = (entry) => {
    syncGeometry(entry, 'y')
    placeThumb(entry, 'y')
    syncGeometry(entry, 'x')
    placeThumb(entry, 'x')
}

const syncScroll = (entry) => {
    // При прокрутке трек должен следовать за видимым краем контейнера,
    // поэтому синхронизируем геометрию, а не только положение бегунка.
    syncGeometry(entry, 'y')
    placeThumb(entry, 'y')
    syncGeometry(entry, 'x')
    placeThumb(entry, 'x')
}

const recomputeAll = () => {
    entries.forEach(syncAll)
}

const bindThumbDrag = (entry, thumb, axis) => {
    thumb.addEventListener('pointerdown', (event) => {
        event.preventDefault()
        thumb.setPointerCapture?.(event.pointerId)
        entry.dragging = true
        setVisibility(entry)

        const track = axis === 'y' ? entry.trackY : entry.trackX
        const trackRect = track.getBoundingClientRect()
        const thumbRect = thumb.getBoundingClientRect()
        const thumbTravel = (axis === 'y' ? trackRect.height - thumbRect.height : trackRect.width - thumbRect.width)
        const scrollTravel = axis === 'y'
            ? entry.el.scrollHeight - entry.el.clientHeight
            : entry.el.scrollWidth - entry.el.clientWidth
        const start = axis === 'y' ? event.clientY : event.clientX
        const startScroll = axis === 'y' ? entry.el.scrollTop : entry.el.scrollLeft

        const move = (moveEvent) => {
            const delta = (axis === 'y' ? moveEvent.clientY : moveEvent.clientX) - start
            const ratio = delta / Math.max(1, thumbTravel)
            if (axis === 'y') entry.el.scrollTop = startScroll + ratio * scrollTravel
            else entry.el.scrollLeft = startScroll + ratio * scrollTravel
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
    // Флаг снимаем: если контейнер вернётся в DOM (keep-alive, v-if),
    // attach() снова навесит оверлей, а не пропустит элемент навсегда.
    delete el[ATTACH_FLAG]
    entry.tracks.forEach((track) => track.remove())
    // Возвращаем исходное позиционирование контейнера.
    el.style.position = entry.restoredPosition
    el.removeEventListener('scroll', entry.onScroll)
    el.removeEventListener('mouseenter', entry.onEnter)
    el.removeEventListener('mouseleave', entry.onLeave)
    entry.resizeObserver?.disconnect()
}

const attach = (el) => {
    if (!el || el.nodeType !== 1) return
    if (el[ATTACH_FLAG]) return
    if (el.matches(SKIP_SELECTOR) || el.closest(SKIP_SELECTOR)) return
    if (!el.parentElement) return

    const vertical = isScrollable(el, 'y')
    const horizontal = isScrollable(el, 'x')
    if (!vertical && !horizontal) return

    el[ATTACH_FLAG] = true
    const entry = { el, tracks: [], hovering: false, hoveringTrack: false, dragging: false }
    entries.set(el, entry)

    // Трек позиционируется абсолютно, поэтому контейнер обязан быть
    // containing block для своих детей: статичный контейнер превращаем
    // в relative и запоминаем исходное inline-значение для detach().
    entry.restoredPosition = el.style.position
    if (getComputedStyle(el).position === 'static') el.style.position = 'relative'

    const makeTrack = (axis) => {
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
        el.appendChild(track)
        entry.tracks.push(track)
        bindThumbDrag(entry, thumb, axis)
        if (axis === 'y') {
            entry.trackY = track
            entry.thumbY = thumb
        } else {
            entry.trackX = track
            entry.thumbX = thumb
        }
    }

    if (vertical) makeTrack('y')
    if (horizontal) makeTrack('x')

    entry.onScroll = () => syncScroll(entry)
    entry.onEnter = () => {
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

    entry.resizeObserver = new ResizeObserver(() => {
        if (!isScrollable(el, 'y') && entry.trackY) {
            const stale = entry.trackY
            stale.remove()
            entry.trackY = entry.thumbY = null
            entry.tracks = entry.tracks.filter((track) => track !== stale)
        }
        if (!isScrollable(el, 'x') && entry.trackX) {
            const stale = entry.trackX
            stale.remove()
            entry.trackX = entry.thumbX = null
            entry.tracks = entry.tracks.filter((track) => track !== stale)
        }
        syncAll(entry)
    })
    entry.resizeObserver.observe(el)

    syncAll(entry)
}

const sweep = (root) => {
    const scope = root && root.nodeType === 1 ? root : document
    if (!scope.querySelectorAll) return
    scope.querySelectorAll('.scrollbar').forEach(attach)
}

const cleanupDetached = () => {
    for (const el of [...entries.keys()]) {
        if (!el.isConnected) detach(el)
    }
}

export const initOverlayScrollbars = () => {
    if (observer) return

    if (!windowBound) {
        windowBound = true
        // Геометрия треков зависит только от размера контейнера, а не от
        // прокрутки страницы: пересчёт по resize, не по scroll.
        window.addEventListener('resize', recomputeAll)
    }

    observer = new MutationObserver((mutations) => {
        let touched = false
        for (const mutation of mutations) {
            if (mutation.addedNodes.length) touched = true
            // Контейнер мог стать скроллируемым уже после монтирования
            // (асинхронные списки): перепроверяем контейнер с изменившимися
            // детьми — как в бекенд-порте overlay-scrollbars.js.
            if (mutation.target && mutation.target.nodeType === 1) attach(mutation.target)
            for (const node of mutation.addedNodes) {
                if (node.nodeType !== 1) continue
                if (node.matches?.('.scrollbar')) attach(node)
                sweep(node)
            }
        }
        cleanupDetached()
        if (!touched) recomputeAll()
    })
    observer.observe(document.body, { childList: true, subtree: true })

    sweep(document)
    cleanupDetached()
}