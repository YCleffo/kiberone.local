import { defineStore } from 'pinia'
import { ref } from 'vue'

export const useContextMenuStore = defineStore('contextMenu', () => {
    const isVisible = ref(false)
    const position = ref({ x: 0, y: 0 })
    const menuItems = ref([])
    const selectedItem = ref(null)
    const menuWidth = ref(220)

    const setMenuWidth = (width) => {
        menuWidth.value = width
    }

    const showMenu = (event, items, item) => {
        if (!event || !event.clientX || !event.clientY) return

        event.preventDefault()

        const menuHeight = items.length * 55
        const windowWidth = window.innerWidth
        const windowHeight = window.innerHeight

        let x = event.clientX
        let y = event.clientY

        if (x + menuWidth.value > windowWidth) {
            x = x - menuWidth.value
        }

        if (y + menuHeight > windowHeight) {
            y = y - menuHeight
        }

        position.value = { x, y }
        menuItems.value = items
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
        setMenuWidth,
        hideMenu
    }
})
