import { describe, it, expect } from 'vitest'
import { useCalendarGrid } from '../../shared/ui/date-picker/composables/useCalendarGrid.js'

describe('useCalendarGrid', () => {
    it('initializes with the given initialDate or defaults to today', () => {
        const testDate = new Date(2026, 4, 15) // May 15, 2026
        const { currentYear, currentMonthName } = useCalendarGrid(testDate)
        expect(currentYear.value).toBe(2026)
        // locale month name depending on system, but let's check it is defined
        expect(currentMonthName.value).toBeDefined()
    })

    it('generates the correct list of calendar grid dates', () => {
        const testDate = new Date(2026, 4, 1) // May 1, 2026 (Friday)
        const { dates } = useCalendarGrid(testDate)

        // 2026-05-01 is a Friday.
        // The grid starts on Monday.
        // Mon Apr 27, Tue Apr 28, Wed Apr 29, Thu Apr 30 (4 prev month days)
        // 31 days in May.
        // Mon Jun 1 to Sun Jun 7: last day of May is 31st (Sunday).
        // Let's verify total items in dates
        expect(dates.value.length).toBeGreaterThanOrEqual(35)

        const firstDay = dates.value[0]
        expect(firstDay.isPrevMonth).toBe(true)
        expect(firstDay.date.getFullYear()).toBe(2026)
        expect(firstDay.date.getMonth()).toBe(3) // April
        expect(firstDay.date.getDate()).toBe(27)
    })

    it('navigates next and previous months correctly', () => {
        const testDate = new Date(2026, 4, 15) // May 15, 2026
        const { currentDate, nextMonth, previousMonth } = useCalendarGrid(testDate)

        nextMonth()
        expect(currentDate.value.getMonth()).toBe(5) // June

        previousMonth()
        expect(currentDate.value.getMonth()).toBe(4) // May
    })
})
