import { describe, expect, it } from 'vitest'
import {
    getActiveGroupBySchedule,
    parseTimeToMinutes
} from '@/features/staff/composables/useGroupSelection.js'

describe('useGroupSelection schedule', () => {
    const sundayGroup = [{ id: 7, day: 'Вс', time: '11:00' }]

    it('selects a group from 15 minutes before the lesson', () => {
        expect(getActiveGroupBySchedule(sundayGroup, new Date(2026, 8, 13, 10, 45))?.id).toBe(7)
    })

    it('keeps a group through 15 minutes after a two-hour lesson', () => {
        expect(getActiveGroupBySchedule(sundayGroup, new Date(2026, 8, 13, 13, 15))?.id).toBe(7)
    })

    it('does not select the group outside the attendance window', () => {
        expect(getActiveGroupBySchedule(sundayGroup, new Date(2026, 8, 13, 10, 44))).toBeNull()
        expect(getActiveGroupBySchedule(sundayGroup, new Date(2026, 8, 13, 13, 16))).toBeNull()
    })

    it('accepts supported separators and rejects invalid time', () => {
        expect(parseTimeToMinutes('18.30')).toBe(1110)
        expect(parseTimeToMinutes('18-30')).toBe(1110)
        expect(parseTimeToMinutes('25:00')).toBeNull()
        expect(parseTimeToMinutes('not-a-time')).toBeNull()
    })
})
