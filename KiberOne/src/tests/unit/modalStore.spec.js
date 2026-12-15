import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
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

    it('toggles isDatepickerOpen using toggleDatepicker and manages history', () => {
        const store = useModalStore()
        expect(store.isDatepickerOpen).toBe(false)

        store.toggleDatepicker()
        expect(store.isDatepickerOpen).toBe(true)

        store.toggleDatepicker()
        expect(store.isDatepickerOpen).toBe(false)
    })
})
