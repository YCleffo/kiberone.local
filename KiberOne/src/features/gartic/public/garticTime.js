/**
 * Работа со временем Gartic Phone. Бэкенд отдаёт server_time и deadline_at
 * в формате 'YYYY-MM-DD HH:MM:SS' (локальное время сервера). Чтобы таймер
 * обратного отсчёта не зависел от часов клиента, считаем смещение серверных
 * часов относительно локальных и используем его при сравнении дедлайнов.
 */

const SERVER_DATE_TIME_PATTERN =
    /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/u

/** Парсит серверную дату в миллисекунды локального времени или null. */
export function parseServerDateTime(value) {
    const match = SERVER_DATE_TIME_PATTERN.exec(String(value ?? ''))
    if (!match) return null
    const [, year, month, day, hours, minutes, seconds] = match
    return new Date(
        Number(year),
        Number(month) - 1,
        Number(day),
        Number(hours),
        Number(minutes),
        Number(seconds)
    ).getTime()
}

/**
 * Смещение серверных часов: server_time − локальное время.
 * Если дату распарсить не удалось, смещение равно 0.
 */
export function serverClockOffset(serverTime, now = Date.now()) {
    const serverMs = parseServerDateTime(serverTime)
    if (serverMs === null) return 0
    return serverMs - now
}

/** Осталось миллисекунд до дедлайна с учётом смещения серверных часов. */
export function millisecondsUntil(deadlineAt, clockOffset, now = Date.now()) {
    const deadlineMs = parseServerDateTime(deadlineAt)
    if (deadlineMs === null) return null
    return deadlineMs - (now + clockOffset)
}

/** Форматирует миллисекунды как «М:СС» для таймера обратного отсчёта. */
export function formatCountdown(milliseconds) {
    const totalSeconds = Math.max(0, Math.ceil((Number(milliseconds) || 0) / 1000))
    const minutes = Math.floor(totalSeconds / 60)
    const seconds = totalSeconds % 60
    return `${minutes}:${String(seconds).padStart(2, '0')}`
}