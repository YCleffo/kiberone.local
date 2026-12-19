import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import BigCalendarScheduleView from '@/shared/ui/date-picker/BigCalendarScheduleView.vue'

describe('BigCalendarScheduleView', () => {
    it('renders schedule days and emits task navigation actions', async () => {
        const task = {
            id: 7,
            date: '2026-12-16',
            time: '12:30',
            direction: 'task',
            description: 'Проверка проекта'
        }
        const wrapper = mount(BigCalendarScheduleView, {
            props: {
                rangeLabel: 'Декабрь 2026 г.',
                eventsCount: 1,
                isMonthCurrent: false,
                days: [
                    {
                        key: '2026-12-16',
                        isToday: true,
                        weekday: 'среда',
                        dayLabel: '16 декабря',
                        tasks: [task]
                    }
                ]
            }
        })

        expect(wrapper.text()).toContain('Декабрь 2026 г.')
        expect(wrapper.text()).toContain('Проверка проекта')

        await wrapper.find('.schedule-task').trigger('click')
        expect(wrapper.emitted('open-task')[0]).toEqual([task])

        await wrapper.findAll('.schedule-nav-btn')[0].trigger('click')
        expect(wrapper.emitted('previous-month')).toHaveLength(1)
    })

    it('renders empty month state', () => {
        const wrapper = mount(BigCalendarScheduleView, {
            props: {
                rangeLabel: 'Январь 2027 г.',
                eventsCount: 0,
                isMonthCurrent: true,
                days: []
            }
        })

        expect(wrapper.text()).toContain('В этом месяце событий нет')
    })
})
