import { onBeforeUnmount, onMounted, ref, watch } from 'vue'

const distance = (rect, x, y) => {
    const dx = Math.max(rect.left - x, 0, x - rect.right)
    const dy = Math.max(rect.top - y, 0, y - rect.bottom)
    return dx * dx + dy * dy
}

// В центре вкладки капсула фиксируется, у края сдвигается к соседней.
const stickyOffset = (pointer, start, size, offsetSize) => {
    const delta = (pointer - start) / size - 0.5
    const travel = Math.max(0, Math.min(0.5, (Math.abs(delta) - 0.18) / 0.64))
    return Math.sign(delta) * travel * offsetSize
}

export function useTabDrag(items, activeIndex, select) {
    const root = ref(null)
    const indicator = ref(null)
    const dragging = ref(false)
    let gesture = null
    let suppressClick = false
    let observer

    const buttons = () => [...root.value.querySelectorAll(':scope > .app-tabs__item')]

    const positionIndicator = () => {
        const button = buttons()[activeIndex.value]
        if (!button) {
            indicator.value = null
            return
        }
        let x = button.offsetLeft
        let y = button.offsetTop
        if (dragging.value && gesture?.index === activeIndex.value && gesture.targets[gesture.index]) {
            const rect = gesture.targets[gesture.index].rect
            x += stickyOffset(gesture.x, rect.left, rect.width, button.offsetWidth)
            y += stickyOffset(gesture.y, rect.top, rect.height, button.offsetHeight)
        }
        indicator.value = {
            width: button.offsetWidth + 'px',
            height: button.offsetHeight + 'px',
            transform: 'translate3d(' + x + 'px, ' + y + 'px, 0)'
        }
    }

    const observeLayout = () => {
        observer?.disconnect()
        observer?.observe(root.value)
        for (const button of buttons()) observer?.observe(button)
        positionIndicator()
    }

    onMounted(() => {
        if (typeof ResizeObserver !== 'undefined') observer = new ResizeObserver(positionIndicator)
        observeLayout()
    })
    watch(items, observeLayout, { flush: 'post' })
    watch(activeIndex, positionIndicator, { flush: 'post' })
    onBeforeUnmount(() => observer?.disconnect())

    const start = event => {
        if (event.button !== 0 || event.isPrimary === false || gesture) return
        suppressClick = false
        const button = event.target.closest('.app-tabs__item')
        if (!button || button.disabled) return

        const targets = buttons().map((element, index) => ({
            index,
            rect: element.getBoundingClientRect(),
            disabled: element.disabled
        }))
        const step = Math.min(...targets.map(({ rect }) => Math.min(rect.width, rect.height))) / 2
        gesture = {
            pointerId: event.pointerId,
            x: event.clientX,
            y: event.clientY,
            index: activeIndex.value,
            targets,
            step: Math.max(1, step)
        }
        button.setPointerCapture?.(event.pointerId)
    }

    const move = event => {
        if (!gesture || event.pointerId !== gesture.pointerId) return
        const dx = event.clientX - gesture.x
        const dy = event.clientY - gesture.y
        const length = Math.hypot(dx, dy)
        if (!dragging.value && length < 4) return

        dragging.value = true
        // Быстрый жест может пересечь несколько кнопок между двумя событиями.
        const steps = Math.ceil(length / gesture.step)
        for (let i = 1; i <= steps; i++) {
            const x = gesture.x + dx * i / steps
            const y = gesture.y + dy * i / steps
            let closest = Infinity
            let index = -1
            for (const target of gesture.targets) {
                const d = distance(target.rect, x, y)
                if (d < closest) {
                    closest = d
                    index = target.index
                }
            }
            if (index === gesture.index || gesture.targets[index].disabled) continue
            gesture.index = index
            select(items.value[index], index)
        }
        gesture.x = event.clientX
        gesture.y = event.clientY
        positionIndicator()
    }

    const finish = event => {
        if (!gesture || event.pointerId !== gesture.pointerId) return
        suppressClick = dragging.value
        dragging.value = false
        gesture = null
        if (suppressClick) {
            positionIndicator()
            if (event.pointerType === 'mouse') buttons()[activeIndex.value]?.focus({ preventScroll: true })
        }
    }

    const guardClick = event => {
        if (!suppressClick || !event.detail) return
        suppressClick = false
        event.preventDefault()
        event.stopPropagation()
    }

    const keydown = event => {
        const direction = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[event.key]
        if (!direction && !['Home', 'End'].includes(event.key)) return
        const enabled = buttons().filter(button => !button.disabled)
        const current = enabled.indexOf(event.target)
        if (current < 0) return
        event.preventDefault()
        const next = direction
            ? (current + direction + enabled.length) % enabled.length
            : event.key === 'Home' ? 0 : enabled.length - 1
        enabled[next].focus()
        enabled[next].click()
    }

    return { root, indicator, dragging, start, move, finish, guardClick, keydown }
}
