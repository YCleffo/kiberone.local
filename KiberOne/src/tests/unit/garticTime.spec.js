import { describe, expect, it } from 'vitest'
import {
    formatCountdown,
    millisecondsUntil,
    parseServerDateTime,
    serverClockOffset
} from '@/features/gartic/public/garticTime.js'

describe('garticTime', () => {
    it('парсит серверную дату в локальные миллисекунды', () => {
        const expected = new Date(2026, 11, 22, 12, 30, 5).getTime()
        expect(parseServerDateTime('2026-12-22 12:30:05')).toBe(expected)
        expect(parseServerDateTime('2026-12-22T12:30:05')).toBe(expected)
        expect(parseServerDateTime('не дата')).toBeNull()
        expect(parseServerDateTime(null)).toBeNull()
    });

    it('считает смещение серверных часов относительно локальных', () => {
        const localNow = parseServerDateTime('2026-12-22 12:00:00')
        expect(serverClockOffset('2026-12-22 12:00:05', localNow)).toBe(5000)
        expect(serverClockOffset('2026-12-22 11:59:58', localNow)).toBe(-2000)
        expect(serverClockOffset('битая дата', localNow)).toBe(0)
    });

    it('считает остаток до дедлайна с учётом смещения', () => {
        const localNow = parseServerDateTime('2026-12-22 12:00:00')
        const deadline = '2026-12-22 12:00:10'
        expect(millisecondsUntil(deadline, 0, localNow)).toBe(10000)
        // Сервер отстаёт на 30 секунд: осталось на 30 секунд больше.
        expect(millisecondsUntil(deadline, -30000, localNow)).toBe(40000)
        expect(millisecondsUntil(null, 0, localNow)).toBeNull()
    });

    it('форматирует обратный отсчёт как М:СС', () => {
        expect(formatCountdown(65000)).toBe('1:05')
        expect(formatCountdown(59900)).toBe('1:00')
        expect(formatCountdown(9000)).toBe('0:09')
        expect(formatCountdown(0)).toBe('0:00')
        expect(formatCountdown(-5000)).toBe('0:00')
    });
})