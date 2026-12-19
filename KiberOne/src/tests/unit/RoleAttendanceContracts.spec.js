import { describe, expect, it } from 'vitest'
import { getRoleLabel, isStudentAccount, roleMapToDb } from '@/features/auth/lib/roleLabels.js'
import { ATTENDANCE_STATUS, isAbsentStatus, isPresentStatus } from '@/shared/lib/attendanceStatus.js'

describe('canonical role and attendance contracts', () => {
    it.each(['assistant', 'Помощник', 'Ассистент', ' ассистент '])(
        'normalizes %s to the assistant code and label',
        (role) => {
            expect(roleMapToDb(role)).toBe('assistant')
            expect(getRoleLabel(role)).toBe('Помощник')
        }
    )

    it.each([
        [{ actor_type: 'student', role: 'student' }, true],
        [{ actor_type: 'student', role: 'Ученик' }, true],
        [{ role: 'Ученик' }, true],
        [{ account_type: 'student' }, true],
        [{ actor_type: 'staff', role: 'Ученик' }, false],
        [{ actor_type: 'parent', role: 'student' }, false],
        [null, false]
    ])('selects students from the account identity', (account, expected) => {
        expect(isStudentAccount(account)).toBe(expected)
    })

    it('preserves unknown legacy roles without treating inherited object properties as codes', () => {
        expect(roleMapToDb('constructor')).toBe('constructor')
        expect(getRoleLabel('constructor')).toBe('constructor')
        expect(getRoleLabel('')).toBe('Не указана')
    })

    it.each([
        [ATTENDANCE_STATUS.PRESENT, true, false],
        [ATTENDANCE_STATUS.LATE, true, false],
        [ATTENDANCE_STATUS.ABSENT, false, true],
        [ATTENDANCE_STATUS.EXCUSED, false, true],
        ['unknown', false, false]
    ])('classifies attendance status %s', (status, present, absent) => {
        expect(isPresentStatus(status)).toBe(present)
        expect(isAbsentStatus(status)).toBe(absent)
    })
})
