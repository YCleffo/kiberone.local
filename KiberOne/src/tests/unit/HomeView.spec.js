import { describe, it, expect, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import HomeView from '@/features/staff/views/HomeView.vue'
import CalendarDatePicker from '@/shared/ui/date-picker/CalendarDatePicker.vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { setupTestPinia } from '@/tests/helpers'

describe('HomeView.vue', () => {
    beforeEach(() => {
        setupTestPinia()
    })

    it('opens the shared modal and preserves a partially selected date range', async () => {
        const modalStore = useModalStore()
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [{ path: '/home', component: HomeView }]
        })
        await router.push('/home')

        const wrapper = mount(HomeView, {
            global: {
                plugins: [router],
                stubs: {
                    BigCalendar: {
                        emits: ['toggle-datepicker'],
                        template: '<button @click="$emit(\'toggle-datepicker\')">Calendar</button>'
                    },
                    FilterCalendar: { template: '<div class="stub-filter-calendar" />' },
                    AppButton: {
                        props: ['ariaLabel', 'title'],
                        emits: ['click'],
                        template: '<button v-bind="$attrs" @click="$emit(\'click\')"><slot /></button>'
                    },
                    AppIcon: { template: '<i class="stub-icon" />' }
                }
            }
        })

        expect(modalStore.isModalVisible).toBe(false)
        await wrapper.get('button').trigger('click')
        expect(modalStore.isModalVisible).toBe(true)
        expect(modalStore.modalContent).toBe(CalendarDatePicker)
        expect(modalStore.params.modalClass).toBe('calendar-picker-modal')
        const day = new Date(2026, 11, 18)
        modalStore.params.onDatesSelected([day], { startDate: day, endDate: null })
        modalStore.params.onClose()
        expect(modalStore.isModalVisible).toBe(false)
        await wrapper.get('button').trigger('click')
        expect(modalStore.params.initialSelection).toEqual({
            dates: [day], startDate: day, endDate: null
        })
        wrapper.unmount()
    })
})
