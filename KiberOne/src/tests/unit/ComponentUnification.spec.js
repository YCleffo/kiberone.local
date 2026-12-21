import { effectScope, ref, nextTick, h } from 'vue'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useCopyToClipboard } from '@/shared/lib/composables/useCopyToClipboard.js'
import { useImageCropper } from '@/shared/lib/composables/useImageCropper.js'
import {
    buildMonthGrid,
    useCalendarGrid
} from '@/shared/ui/date-picker/composables/useCalendarGrid.js'
import CalendarPickerPanel from '@/shared/ui/date-picker/CalendarPickerPanel.vue'
import AppFloatingPopover from '@/shared/ui/navigation/menus/AppFloatingPopover.vue'
import AppMobileListItem from '@/shared/ui/navigation/lists/AppMobileListItem.vue'
import AppConfirmDialog from '@/shared/ui/feedback/dialogs/AppConfirmDialog.vue'
import AppFormDialog from '@/shared/ui/feedback/dialogs/AppFormDialog.vue'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppFormActions from '@/shared/ui/actions/AppFormActions.vue'
import AppGlobalModalsHost from '@/app/app-shell/AppGlobalModalsHost.vue'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import Cropper from 'cropperjs'

vi.mock('cropperjs', () => ({
    default: vi.fn(function () {
        return {
            destroy: vi.fn(),
            rotate: vi.fn(),
            reset: vi.fn(),
            rotateTo: vi.fn(),
            zoom: vi.fn(),
            scaleX: vi.fn(),
            scaleY: vi.fn(),
            getData: vi.fn(() => ({ scaleX: 1, scaleY: 1 })),
            getCroppedCanvas: vi.fn(() => 'canvas')
        }
    })
}))

afterEach(() => {
    vi.useRealTimers()
    document.body.innerHTML = ''
})

describe('unified components', () => {
    it('restarts copy feedback and disposes pending timers', async () => {
        vi.useFakeTimers()
        const writeText = vi.fn().mockResolvedValue(undefined)
        Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText } })
        const scope = effectScope()
        const { feedback, copy } = scope.run(() => useCopyToClipboard())
        await copy('one', 'first')
        vi.advanceTimersByTime(1500)
        await copy('two', 'second')
        vi.advanceTimersByTime(1500)
        expect(feedback.value).toBe('second')
        vi.advanceTimersByTime(500)
        expect(feedback.value).toBe('')
        await copy('three', 'third')
        scope.stop()
        expect(feedback.value).toBe('')
        expect(vi.getTimerCount()).toBe(0)
    })

    it('ignores a clipboard response after the owning scope has closed', async () => {
        let complete
        Object.defineProperty(navigator, 'clipboard', {
            configurable: true,
            value: {
                writeText: () =>
                    new Promise((resolve) => {
                        complete = resolve
                    })
            }
        })
        const scope = effectScope()
        const { feedback, copy } = scope.run(() => useCopyToClipboard())
        const pending = copy('secret')
        scope.stop()
        complete()
        expect(await pending).toBe(false)
        expect(feedback.value).toBe('')
    })

    it('builds a complete Monday-first leap month and navigates the shared calendar state', async () => {
        const grid = buildMonthGrid(new Date(2024, 1, 1))
        expect(grid[0].date.getDay()).toBe(1)
        expect(grid.filter((day) => !day.isPrevMonth && !day.isNextMonth)).toHaveLength(29)
        expect(grid.length % 7).toBe(0)
        const calendar = useCalendarGrid(new Date(2024, 1, 10))
        const wrapper = mount(CalendarPickerPanel, { props: { calendar, isSelected: () => false } })
        await wrapper.find('.next__btn').trigger('click')
        expect(calendar.currentDate.value.getMonth()).toBe(2)
        await wrapper.find('.year-btn').trigger('click')
        expect(calendar.viewMode.value).toBe('years')
        await wrapper.find('.year-cell').trigger('click')
        expect(calendar.viewMode.value).toBe('months')
        await wrapper.findAll('.month-cell')[0].trigger('click')
        expect(calendar.viewMode.value).toBe('days')
        expect(calendar.currentDate.value.getMonth()).toBe(0)
        wrapper.unmount()
    })

    it('does not dismiss confirmation when a pointer gesture begins inside the dialog', async () => {
        const wrapper = mount(AppConfirmDialog, {
            props: { modelValue: true },
            attachTo: document.body
        })
        const card = document.querySelector('.app-confirm-dialog__card')
        const backdrop = document.querySelector('.app-confirm-dialog__backdrop')
        card.dispatchEvent(new Event('pointerdown', { bubbles: true }))
        backdrop.click()
        expect(wrapper.emitted('cancel')).toBeUndefined()
        backdrop.dispatchEvent(new Event('pointerdown', { bubbles: true }))
        backdrop.click()
        expect(wrapper.emitted('cancel')).toHaveLength(1)
        wrapper.unmount()
    })

    it('keeps external dialog actions associated with their original form', async () => {
        const submit = vi.fn()
        const wrapper = mount(AppFormDialog, {
            props: { title: 'Редактирование' },
            slots: {
                default: () => h(AppForm, { onSubmit: submit }, {
                    default: () => h(AppFormActions)
                })
            },
            attachTo: document.body
        })
        await nextTick()
        const button = document.querySelector('.app-dialog-surface__footer button[type="submit"]')
        expect(button).not.toBeNull()
        expect(button.closest('.modal-content')).toBeNull()
        expect(button.form).toBe(document.querySelector('.modal-content form'))
        button.click()
        expect(submit).toHaveBeenCalledTimes(1)
        wrapper.unmount()
    })

    it('resolves only the current confirmation when the application hosts a queue', async () => {
        const pinia = createPinia()
        setActivePinia(pinia)
        const confirm = useConfirm()
        confirm.resetConfirmQueue()
        const wrapper = mount(AppGlobalModalsHost, {
            global: { plugins: [pinia] },
            attachTo: document.body
        })
        const first = confirm({ title: 'First' })
        const second = confirm({ title: 'Second' })
        const third = confirm({ title: 'Third' })
        await nextTick()
        document.querySelector('.app-confirm-dialog__btn-confirm').click()
        expect(await first).toBe(true)
        await nextTick()
        expect(confirm.state.title).toBe('Second')
        expect(confirm.state.isOpen).toBe(true)
        document.querySelector('.app-confirm-dialog__btn-cancel').click()
        expect(await second).toBe(false)
        await nextTick()
        expect(confirm.state.title).toBe('Third')
        expect(confirm.state.isOpen).toBe(true)
        document.querySelector('.app-confirm-dialog__btn-confirm').click()
        expect(await third).toBe(true)
        wrapper.unmount()
        confirm.resetConfirmQueue()
    })

    it('closes the floating panel on outside click and Escape, including teleported select protection', async () => {
        const target = document.createElement('div')
        target.id = 'floating-test-target'
        document.body.append(target)
        const wrapper = mount(AppFloatingPopover, {
            props: { target: '#floating-test-target', modelValue: true },
            slots: {
                trigger: '<button>Open</button>',
                default: '<div id="nested-trigger">Content</div>'
            }
        })
        document.querySelector('#nested-trigger').click()
        expect(wrapper.emitted('update:modelValue')).toBeUndefined()
        const panel = document.createElement('div')
        panel.className = 'app-select-dropdown'
        panel.innerHTML =
            '<div role="listbox" aria-labelledby="nested-trigger"><button>Option</button></div>'
        document.body.append(panel)
        panel.querySelector('button').click()
        expect(wrapper.emitted('update:modelValue')).toBeUndefined()
        document.body.click()
        expect(wrapper.emitted('update:modelValue')).toEqual([[false]])
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
        expect(wrapper.emitted('update:modelValue')).toEqual([[false], [false]])
        wrapper.unmount()
    })

    it('uses the same mobile list header and exposes expanded state', async () => {
        const wrapper = mount(AppMobileListItem, {
            props: { compact: true, isOpen: false },
            slots: { header: '<span>Student</span>', default: '<div>Details</div>' }
        })
        const trigger = wrapper.get('[role="button"]')
        expect(trigger.attributes('aria-expanded')).toBe('false')
        expect(wrapper.text()).not.toContain('Details')
        await trigger.trigger('keydown', { key: 'Enter' })
        expect(wrapper.emitted('toggle')).toHaveLength(1)
        await wrapper.setProps({ isOpen: true })
        expect(wrapper.text()).toContain('Details')
        expect(trigger.attributes('aria-expanded')).toBe('true')
        wrapper.unmount()
    })

    it('reuses cropper configuration and destroys replaced and disposed instances', () => {
        const image = ref(document.createElement('img'))
        const scope = effectScope()
        const crop = scope.run(() => useImageCropper(image, { outputSize: 660 }))
        crop.init()
        const first = Cropper.mock.results.at(-1).value
        expect(Cropper).toHaveBeenLastCalledWith(
            image.value,
            expect.objectContaining({ aspectRatio: 1, viewMode: 1 })
        )
        expect(crop.getCroppedCanvas()).toBe('canvas')
        expect(first.getCroppedCanvas).toHaveBeenCalledWith({ width: 660, height: 660 })
        crop.rotate(90)
        expect(first.rotate).toHaveBeenCalledWith(90)
        crop.flip('horizontal')
        crop.flip('vertical')
        crop.zoom(0.1)
        expect(first.scaleX).toHaveBeenCalledWith(-1)
        expect(first.scaleY).toHaveBeenCalledWith(-1)
        expect(first.zoom).toHaveBeenCalledWith(0.1)
        crop.init()
        expect(first.destroy).toHaveBeenCalledTimes(1)
        const second = Cropper.mock.results.at(-1).value
        scope.stop()
        expect(second.destroy).toHaveBeenCalledTimes(1)
        expect(crop.getCroppedCanvas()).toBeUndefined()
    })
})
