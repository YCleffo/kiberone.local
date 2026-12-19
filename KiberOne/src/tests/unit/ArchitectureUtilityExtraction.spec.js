import { describe, expect, it } from 'vitest'
import {
    formatAttendanceDate,
    normalizeAttendancePresence,
    createAttendanceRow
} from '@/features/staff/lib/attendanceUtils.js'
import {
    getSettingsSliderProgress,
    normalizeSettingsColorHex
} from '@/features/settings/lib/settingsUtils.js'
import {
    normalizeGroupSearch,
    compareGroupDirectoryValues
} from '@/features/staff/lib/groupDirectoryUtils.js'
import {
    parseBigCalendarDate,
    cloneBigCalendarDate
} from '@/shared/ui/date-picker/bigCalendarUtils.js'
import {
    getActivityCategoryBadgeVariant,
    getActivityResultLabel,
    getActivityMetadataEntries
} from '@/features/staff/lib/activityLogUtils.js'
import {
    parseStaffPresenceTime,
    isStaffPresenceFresh,
    isEntityOnline
} from '@/features/staff/lib/presenceUtils.js'

describe('architecture utility extraction', () => {
    it('normalizes presence timestamps and entity online state', () => {
        const now = Date.now()
        const timestamp = new Date(now - 60_000).toISOString()
        expect(parseStaffPresenceTime(timestamp)).toBeGreaterThan(0)
        expect(isStaffPresenceFresh(timestamp, 120_000, now)).toBe(true)
        expect(
            isEntityOnline(
                { id: 7, is_online: 1, last_visit: timestamp },
                {},
                120_000
            )
        ).toBe(true)
    })
    it('provides canonical activity presentation helpers', () => {
        expect(getActivityCategoryBadgeVariant('attendance')).toBe('success')
        expect(getActivityResultLabel('success')).toBe('Успешно')
        expect(getActivityMetadataEntries({ student_id: 42 })).toEqual([
            { key: 'student_id', label: 'ID ученика', value: '42' }
        ])
    })
    it('normalizes attendance dates and presence consistently', () => {
        expect(formatAttendanceDate(new Date(2026, 11, 16))).toBe('2026-12-16')
        expect(normalizeAttendancePresence({ status: 'present' })).toEqual({
            present: 1,
            absent: 0
        })
        expect(
            createAttendanceRow({ id: 42 }, null, {
                selectedDate: new Date(2026, 11, 16),
                selectedGroupId: 9
            })
        ).toMatchObject({
            student_id: 42,
            group_id: 9,
            date: '2026-12-16',
            present: 1,
            absent: 0
        })
    })

    it('normalizes settings slider and color values', () => {
        expect(getSettingsSliderProgress(12, 0, 24)).toBe(50)
        expect(normalizeSettingsColorHex('#abc')).toBe('#aabbcc')
        expect(normalizeSettingsColorHex('rgb(34, 96, 255)')).toBe('#2260ff')
    })

    it('normalizes group search and sorting values', () => {
        expect(normalizeGroupSearch('  ПН  ').replace(/ё/g, 'е')).toBe('пн')
        expect(compareGroupDirectoryValues('Группа 2', 'Группа 10', 'asc')).toBeLessThan(0)
    })

    it('parses and clones calendar dates without time', () => {
        expect(parseBigCalendarDate('16.12.2026').toDateString()).toBe(
            new Date(2026, 11, 16).toDateString()
        )
        expect(cloneBigCalendarDate(new Date(2026, 11, 16, 18, 30)).getHours()).toBe(0)
    })
})
