import { defineStore } from 'pinia'
import { ref } from 'vue'
import { getUiScale } from '@/shared/lib/uiScale.js'

export const isInteractiveRowClick = (event) => {
    const target = event?.target
    if (!target || typeof target.closest !== 'function') return false
    return Boolean(
        target.closest(
            'button, a, input, label, select, textarea, [role="checkbox"], [role="button"], [role="menuitem"]'
        )
    )
}

export const normalizeContextMenuEvent = (event) => {
    const target = event?.currentTarget
    const rect =
        target && typeof target.getBoundingClientRect === 'function'
            ? target.getBoundingClientRect()
            : null
    const rawX = Number(event?.clientX) || 0
    const rawY = Number(event?.clientY) || 0
    return {
        clientX: rawX || (rect ? rect.right : 0),
        clientY: rawY || (rect ? rect.bottom + 4 : 0),
        preventDefault: () => event?.preventDefault?.(),
        stopPropagation: () => event?.stopPropagation?.()
    }
}

export const useContextMenuStore = defineStore('contextMenu', () => {
    const isVisible = ref(false)
    const position = ref({ x: 0, y: 0 })
    const menuItems = ref([])
    const selectedItem = ref(null)
    const menuWidth = ref(180)
    const activeWidth = ref(180)

    const setMenuWidth = (width) => {
        menuWidth.value = width
    }

    const showMenu = (event, items, item) => {
        if (!event || !Array.isArray(items)) return
        event.preventDefault?.()
        const visibleItems = items.filter((menuItem) => menuItem && !menuItem.hidden)
        if (visibleItems.length === 0) return

        const longestLabel = visibleItems.reduce(
            (max, menuItem) => Math.max(max, String(menuItem.label || '').length),
            0
        )
        const hasIcon = visibleItems.some((menuItem) => Boolean(menuItem.icon))
        const contentWidth = Math.ceil(longestLabel * 7.5) + (hasIcon ? 60 : 36)
        const width = Math.min(320, Math.max(menuWidth.value, contentWidth))
        activeWidth.value = width
        const menuHeight = visibleItems.length * 40
        const zoom = getUiScale()
        const windowWidth = (typeof window !== 'undefined' ? window.innerWidth : 1024) / zoom
        const windowHeight = (typeof window !== 'undefined' ? window.innerHeight : 768) / zoom
        const margin = 8

        const rawX = (Number(event.clientX) || 0) / zoom
        const rawY = (Number(event.clientY) || 0) / zoom
        let x = rawX
        let y = rawY

        if (x + width > windowWidth - margin) x -= width
        if (y + menuHeight > windowHeight - margin) y -= menuHeight

        x = Math.max(margin, Math.min(x, Math.max(margin, windowWidth - width - margin)))
        y = Math.max(margin, Math.min(y, Math.max(margin, windowHeight - menuHeight - margin)))

        position.value = { x, y }
        menuItems.value = visibleItems
        selectedItem.value = item
        isVisible.value = true
    }

    const hideMenu = () => {
        isVisible.value = false
    }

    return {
        isVisible,
        position,
        menuItems,
        selectedItem,
        showMenu,
        menuWidth,
        activeWidth,
        setMenuWidth,
        hideMenu
    }
})
