import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { toValidDate, formatLastVisit } from '@/shared/lib/dateHelpers.js'

describe('dateHelpers.js - formatLastVisit', () => {
    beforeEach(() => {
        vi.useFakeTimers()
        vi.setSystemTime(new Date('2026-09-09T15:00:00'))
    })

    afterEach(() => {
        vi.useRealTimers()
    })

    it('returns "В сети" when isOnline is true', () => {
        expect(formatLastVisit(null, true)).toBe('В сети')
        expect(formatLastVisit('2026-09-01 12:00:00', true)).toBe('В сети')
    })

    it('returns fallback when value is empty or invalid', () => {
        expect(formatLastVisit(null, false)).toBe('—')
        expect(formatLastVisit('', false, 'Никогда')).toBe('Никогда')
        expect(formatLastVisit('invalid-date', false)).toBe('—')
    })

    it('formats today relative time', () => {
        const result = formatLastVisit('2026-09-09 11:30:00')
        expect(result).toMatch(/^Сегодня в 11:30/)
    })

    it('formats yesterday relative time', () => {
        const result = formatLastVisit('2026-09-08 18:45:00')
        expect(result).toMatch(/^Вчера в 18:45/)
    })

    it('formats older date with date and time', () => {
        const result = formatLastVisit('2026-08-15 10:20:00')
        expect(result).toContain('15.08.2026')
        expect(result).toContain('10:20')
    })

    it('handles numeric epoch timestamps', () => {
        const ts = new Date('2026-09-09T14:10:00').getTime()
        const result = formatLastVisit(ts)
        expect(result).toMatch(/^Сегодня в 14:10/)
    })

    it('parses valid dates with toValidDate', () => {
        expect(toValidDate(null)).toBeNull()
        expect(toValidDate('2026-09-09 10:00:00')).toBeInstanceOf(Date)
    })
})
