import { describe, it, expect, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import HomeView from '@/features/staff/views/HomeView.vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { setupTestPinia } from '@/tests/helpers'

describe('HomeView.vue', () => {
    beforeEach(() => {
        setupTestPinia()
    })

    it('renders left side and toggle button, toggling calendar visibility via modalStore', async () => {
        const modalStore = useModalStore()
        modalStore.isDatepickerToggle = false

        const wrapper = mount(HomeView, {
            global: {
                stubs: {
                    CalendarDatePicker: { template: '<div class="stub-calendar-date-picker" />' },
                    BigCalendar: { template: '<div class="stub-big-calendar" />' },
                    FilterCalendar: { template: '<div class="stub-filter-calendar" />' },
                    AppButton: { template: '<button><slot /></button>' },
                    AppIcon: { template: '<i class="stub-icon" />' }
                }
            }
        })

        const leftSide = wrapper.find('.left__side')
        expect(leftSide.exists()).toBe(true)
        expect(leftSide.classes()).not.toContain('hidden')

        const toggleBtn = wrapper.find('.left__side__toggle__btn')
        expect(toggleBtn.exists()).toBe(true)
        expect(toggleBtn.classes()).not.toContain('dissable')

        // Click toggle button to hide calendar
        await toggleBtn.trigger('click')

        expect(modalStore.isDatepickerToggle).toBe(true)
        expect(wrapper.find('.left__side').classes()).toContain('hidden')
        expect(wrapper.find('.left__side__toggle__btn').classes()).toContain('dissable')

        // Click toggle button to show calendar again
        await toggleBtn.trigger('click')

        expect(modalStore.isDatepickerToggle).toBe(false)
        expect(wrapper.find('.left__side').classes()).not.toContain('hidden')
        expect(wrapper.find('.left__side__toggle__btn').classes()).not.toContain('dissable')
    })
})
