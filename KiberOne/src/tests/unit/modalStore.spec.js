import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { createStorageMock, setupTestPinia } from '@/tests/helpers'

describe('modalStore', () => {
    const originalInnerWidth = window.innerWidth

    beforeEach(() => {
        setupTestPinia()
        Object.defineProperty(globalThis, 'localStorage', {
            value: createStorageMock(),
            configurable: true
        })
        localStorage.clear()
    })

    afterEach(() => {
        Object.defineProperty(window, 'innerWidth', {
            value: originalInnerWidth,
            configurable: true
        })
        vi.restoreAllMocks()
    })

    it('keeps the mobile header clock visible by default', () => {
        Object.defineProperty(window, 'innerWidth', {
            value: 460,
            configurable: true
        })

        const store = useModalStore()

        expect(store.resolvedHeadersControls).toBe(false)
    })

    it('does not keep broken modal history state after pushState failure', () => {
        const store = useModalStore()
        vi.spyOn(window.history, 'pushState').mockImplementation(() => {
            throw new Error('bad state')
        })

        store.pushHistory()

        expect(store.historyStackCount).toBe(0)
        expect(store.isProgrammaticPop).toBe(false)
    })

    it('reuses the same history entry when replacing an already open modal', () => {
        const store = useModalStore()
        const componentA = {}
        const componentB = {}

        store.openModal('First', componentA)
        store.pushOnBeforeCloseHandler(() => true)
        store.openModal('Second', componentB, { value: 42 })

        expect(store.historyStackCount).toBe(1)
        expect(store.modalTitle).toBe('Second')
        expect(store.modalContent).toBe(componentB)
        expect(store.params).toEqual({ value: 42 })
        expect(store.onBeforeCloseStack).toEqual([])
    })

    it('toggles isDatepickerToggle using toggleDatepickerBtn and toggleSetting', () => {
        const store = useModalStore()
        const initial = store.isDatepickerToggle

        store.toggleDatepickerBtn()
        expect(store.isDatepickerToggle).toBe(!initial)

        store.toggleDatepickerBtn()
        expect(store.isDatepickerToggle).toBe(initial)
    })

    it('persists calendarViewMode in localStorage and database settings', () => {
        const store = useModalStore()
        expect(store.calendarViewMode).toBe('calendar')

        store.syncWithDatabase = vi.fn().mockResolvedValue()
        store.setAndPersistSetting('calendarViewMode', 'schedule')

        expect(store.calendarViewMode).toBe('schedule')
        expect(JSON.parse(localStorage.getItem('calendarViewMode'))).toBe('schedule')
        expect(store.syncWithDatabase).toHaveBeenCalledTimes(1)

        store.loadSettingsFromObject({ calendarViewMode: 'calendar' })
        expect(store.calendarViewMode).toBe('calendar')
    })

    it('applies global border radius independently', () => {
        const store = useModalStore()
        store.syncWithDatabase = vi.fn().mockResolvedValue()
        const root = document.documentElement

        expect(store.uiRadius).toBe(12)

        store.applyUiShapeSettings()
        expect(root.style.getPropertyValue('--ui-radius')).toBe('12px')

        store.setUiRadius(20)
        expect(store.uiRadius).toBe(20)
        expect(root.style.getPropertyValue('--ui-radius')).toBe('20px')
        expect(JSON.parse(localStorage.getItem('uiRadius'))).toBe(20)
        expect(store.syncWithDatabase).toHaveBeenCalledTimes(1)

        store.setUiRadius(999)
        expect(store.uiRadius).toBe(24)
        expect(root.style.getPropertyValue('--ui-radius')).toBe('24px')

        store.loadSettingsFromObject({ uiRadius: 18 })
        expect(store.uiRadius).toBe(18)
        expect(root.style.getPropertyValue('--ui-radius')).toBe('18px')

        localStorage.setItem('uiRadius', JSON.stringify(8))
        store.loadStateFromLocalStorage()
        expect(store.uiRadius).toBe(8)
        expect(root.style.getPropertyValue('--ui-radius')).toBe('8px')
    })

    it('migrates legacy uiShapeScale to uiRadius', () => {
        const store = useModalStore()
        const root = document.documentElement
        localStorage.removeItem('uiRadius')
        localStorage.setItem('uiShapeScale', JSON.stringify(150))
        localStorage.setItem('timeColumn', 'true')
        localStorage.setItem('bgVisRadius', '80')

        store.loadStateFromLocalStorage()
        expect(store.uiRadius).toBe(18)
        expect(root.style.getPropertyValue('--ui-radius')).toBe('18px')
        expect(localStorage.getItem('uiRadius')).toBe('18')
        expect(localStorage.getItem('uiShapeScale')).toBeNull()
        expect(localStorage.getItem('timeColumn')).toBeNull()
        expect(localStorage.getItem('bgVisRadius')).toBeNull()

        store.loadSettingsFromObject({ uiShapeScale: 50 })
        expect(store.uiRadius).toBe(6)
        expect(root.style.getPropertyValue('--ui-radius')).toBe('6px')
    })

    it('applies global interface scale with clamping and persistence', () => {
        const store = useModalStore()
        store.syncWithDatabase = vi.fn().mockResolvedValue()
        const root = document.documentElement

        expect(store.uiScale).toBe(100)

        store.applyUiShapeSettings()
        expect(root.style.getPropertyValue('--ui-scale')).toBe('1')

        store.setUiScale(110)
        expect(store.uiScale).toBe(110)
        expect(root.style.getPropertyValue('--ui-scale')).toBe('1.1')
        expect(JSON.parse(localStorage.getItem('uiScale'))).toBe(110)
        expect(store.syncWithDatabase).toHaveBeenCalledTimes(1)

        store.setUiScale(999)
        expect(store.uiScale).toBe(125)
        expect(root.style.getPropertyValue('--ui-scale')).toBe('1.25')

        store.setUiScale(10)
        expect(store.uiScale).toBe(75)
        expect(root.style.getPropertyValue('--ui-scale')).toBe('0.75')

        store.loadSettingsFromObject({ uiScale: 85 })
        expect(store.uiScale).toBe(85)
        expect(root.style.getPropertyValue('--ui-scale')).toBe('0.85')

        localStorage.setItem('uiScale', JSON.stringify(120))
        store.loadStateFromLocalStorage()
        expect(store.uiScale).toBe(120)
        expect(root.style.getPropertyValue('--ui-scale')).toBe('1.2')
    })
})
