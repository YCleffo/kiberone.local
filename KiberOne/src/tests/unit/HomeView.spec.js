import { describe, it, expect, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import HomeView from '@/features/staff/views/HomeView.vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { setupTestPinia } from '@/tests/helpers'

describe('HomeView.vue', () => {
    beforeEach(() => {
        setupTestPinia()
    })

    it('opens calendar panel as a fullscreen modal with icon close button', async () => {
        const modalStore = useModalStore()
        modalStore.isDatepickerOpen = false

        const wrapper = mount(HomeView, {
            global: {
                stubs: {
                    CalendarDatePicker: {
                        template: '<div class="stub-calendar-date-picker" />',
                        methods: { resetSelection() {} }
                    },
                    BigCalendar: { template: '<div class="stub-big-calendar" />' },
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

        const leftSide = wrapper.find('.left__side')
        expect(leftSide.exists()).toBe(true)
        expect(leftSide.classes()).not.toContain('open')
        expect(wrapper.find('.left__side__toggle__btn').exists()).toBe(false)

        modalStore.isDatepickerOpen = true
        await wrapper.vm.$nextTick()

        expect(wrapper.find('.left__side').classes()).toContain('open')
        expect(wrapper.find('.left__side').text()).not.toContain('Закрыть')
        expect(wrapper.find('.left__side__close-btn').exists()).toBe(true)
        expect(wrapper.find('.left__side .stub-filter-calendar').exists()).toBe(false)

        await wrapper.find('.left__side__close-btn').trigger('click')
        expect(modalStore.isDatepickerOpen).toBe(false)
    })
})
