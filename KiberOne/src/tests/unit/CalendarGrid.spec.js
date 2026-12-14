import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import CalendarGrid from '@/shared/ui/date-picker/CalendarGrid.vue'

describe('CalendarGrid.vue', () => {
    const defaultProps = {
        dates: [
            { date: new Date(2026, 4, 1), isPrevMonth: false, isNextMonth: false },
            { date: new Date(2026, 4, 2), isPrevMonth: false, isNextMonth: false }
        ],
        localizedDaysOfWeek: ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'],
        isSelected: () => false,
        isToday: () => false
    }

    it('renders localized days of week headers correctly', () => {
        const wrapper = mount(CalendarGrid, {
            props: defaultProps
        })
        const weekdays = wrapper.findAll('.weekday')
        expect(weekdays.length).toBe(7)
        expect(weekdays[0].text()).toBe('Пн')
    })

    it('renders the grid days correctly', () => {
        const wrapper = mount(CalendarGrid, {
            props: defaultProps
        })
        const days = wrapper.findAll('.day:not(.weekday)')
        expect(days.length).toBe(2)
        expect(days[0].text()).toBe('1')
        expect(days[1].text()).toBe('2')
    })

    it('emits select event when a day is clicked', async () => {
        const wrapper = mount(CalendarGrid, {
            props: defaultProps
        })
        const days = wrapper.findAll('.day:not(.weekday)')
        await days[0].trigger('click')

        expect(wrapper.emitted()).toHaveProperty('select')
        expect(wrapper.emitted('select')[0][0]).toEqual(defaultProps.dates[0])
    })
})
