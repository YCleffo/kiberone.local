import { beforeEach, describe, expect, it, vi } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'

const setViewport = (width, height) => {
    Object.defineProperty(window, 'innerWidth', { value: width, configurable: true })
    Object.defineProperty(window, 'innerHeight', { value: height, configurable: true })
}

describe('contextMenuStore', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        setViewport(1440, 900)
        vi.clearAllMocks()
    })

    it('opens down-right from cursor when there is enough space', () => {
        const store = useContextMenuStore()
        const items = [
            { label: 'Редактировать', icon: 'edit', action: vi.fn() },
            { label: 'Удалить', icon: 'trash', danger: true, action: vi.fn() }
        ]
        store.showMenu({ clientX: 100, clientY: 120, preventDefault: vi.fn() }, items, { id: 1 })
        expect(store.isVisible).toBe(true)
        expect(store.position).toEqual({ x: 100, y: 120 })
        expect(store.activeWidth).toBeGreaterThanOrEqual(180)
    })

    it('flips above-left of cursor near the bottom-right corner', () => {
        setViewport(1024, 768)
        const store = useContextMenuStore()
        const items = [
            { label: 'Редактировать', icon: 'edit', action: vi.fn() },
            { label: 'Выдать временный пароль', icon: 'reset-icon', action: vi.fn() },
            { label: 'Удалить', icon: 'trash', danger: true, action: vi.fn() }
        ]
        store.showMenu({ clientX: 1010, clientY: 760, preventDefault: vi.fn() }, items, { id: 2 })
        expect(store.position.x + store.activeWidth).toBeLessThanOrEqual(1010)
        expect(store.position.y + items.length * 40).toBeLessThanOrEqual(760)
        expect(store.position.x).toBeLessThan(1010)
        expect(store.position.y).toBeLessThan(760)
    })

    it('filters hidden items and hides menu', () => {
        const store = useContextMenuStore()
        store.showMenu(
            { clientX: 10, clientY: 10 },
            [{ label: 'Скрытый', hidden: true }, { label: 'Видимый', action: vi.fn() }],
            null
        )
        expect(store.menuItems.map((item) => item.label)).toEqual(['Видимый'])
        store.hideMenu()
        expect(store.isVisible).toBe(false)
    })

    it('reserves room for the selected name and clears it for an untitled menu', () => {
        setViewport(1024, 768)
        const store = useContextMenuStore()
        const items = [{ label: 'Редактировать', action: vi.fn() }]
        const event = { clientX: 1000, clientY: 740 }
        store.showMenu(event, items, { id: 1 }, 'Иван Петров')
        expect(store.menuTitle).toBe('Иван Петров')
        expect(store.position.y + 80).toBeLessThanOrEqual(740)
        store.showMenu(event, items, null)
        expect(store.menuTitle).toBe('')
    })
})
