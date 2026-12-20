import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import CalendarDatePicker from '@/shared/ui/date-picker/CalendarDatePicker.vue'

describe('calendar ranges', () => {
    it('keeps the viewed month when selecting an endpoint and includes every day across months exactly once', async () => {
        const wrapper = mount(CalendarDatePicker, { props: { month: new Date(2024, 0, 1) } })
        const day = (number) =>
            wrapper
                .findAll('button.day:not(.prev):not(.next)')
                .find((button) => button.text() === String(number))
        await day(31).trigger('click')
        expect(wrapper.find('.month-btn').text()).toBe('январь')
        await wrapper.find('.next__btn').trigger('click')
        await wrapper.find('.next__btn').trigger('click')
        await day(2).trigger('click')
        const [range] = wrapper.emitted('datesSelected').at(-1)
        expect(range).toHaveLength(32)
        expect(range[0]).toEqual(new Date(2024, 0, 31))
        expect(range[31]).toEqual(new Date(2024, 2, 2))
        expect(range).toContainEqual(new Date(2024, 1, 29))
        expect(new Set(range.map((date) => date.getTime())).size).toBe(range.length)
        wrapper.unmount()
    })
})
