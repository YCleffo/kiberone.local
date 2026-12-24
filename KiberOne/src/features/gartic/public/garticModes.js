/**
 * Метаданные режимов Gartic Phone для интерфейса: русские подписи, короткие
 * описания правил и минимум игроков. Соответствует GarticMode на бэкенде.
 */

export const MAX_PLAYERS = 16

export const GARTIC_MODES = [
    {
        id: 'normal',
        label: 'Обычный',
        description: 'Пишите и рисуйте по очереди',
        minPlayers: 3
    },
    {
        id: 'secret',
        label: 'Секрет',
        description: 'Результаты скрыты до конца игры',
        minPlayers: 3
    },
    {
        id: 'story',
        label: 'История',
        description: 'Только предложения',
        minPlayers: 3
    },
    {
        id: 'icebreaker',
        label: 'Ледокол',
        description: 'Предложение → рисунок',
        minPlayers: 3
    },
    {
        id: 'sandwich',
        label: 'Сендвич',
        description: 'Текст и рисунки чередуются',
        minPlayers: 3
    },
    {
        id: 'masterpiece',
        label: 'Шедевр',
        description: 'Один свободный рисунок без лимита',
        minPlayers: 1
    },
    {
        id: 'solo',
        label: 'Соло',
        description: 'Анимация из 5 кадров',
        minPlayers: 1
    }
]

export const STATUS_LABELS = {
    lobby: 'Лобби',
    playing: 'Игра идёт',
    finished: 'Игра завершена'
}

export function getModeById(modeId) {
    return GARTIC_MODES.find((mode) => mode.id === modeId) || null
}

export function getStatusLabel(status) {
    return STATUS_LABELS[status] || status || '—'
}

/** Русская форма слова «игрок» для счётчика: 1 игрок, 2 игрока, 5 игроков. */
export function playersWord(count) {
    const value = Math.abs(Math.trunc(Number(count) || 0))
    const mod10 = value % 10
    const mod100 = value % 100
    if (mod10 === 1 && mod100 !== 11) return 'игрок'
    if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return 'игрока'
    return 'игроков'
}