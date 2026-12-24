import { describe, expect, it } from 'vitest'
import {
    MAX_STROKES,
    TASK_TEXT_MAX_LENGTH,
    participantsToActors,
    validateDrawing,
    validateTaskText
} from '@/features/gartic/public/garticPayload.js'

describe('validateTaskText', () => {
    it('принимает текст от 1 до 500 символов и обрезает пробелы', () => {
        expect(validateTaskText('Кот')).toEqual({ valid: true, text: 'Кот', error: '' })
        expect(validateTaskText('  Кот  ').text).toBe('Кот')
        expect(validateTaskText('я'.repeat(TASK_TEXT_MAX_LENGTH)).valid).toBe(true)
    });

    it('отклоняет пустой текст и переполнение', () => {
        const empty = validateTaskText('   ')
        expect(empty.valid).toBe(false)
        expect(empty.error).toBeTruthy()
        expect(validateTaskText('').valid).toBe(false)
        expect(validateTaskText(null).valid).toBe(false)

        const overflow = validateTaskText('я'.repeat(TASK_TEXT_MAX_LENGTH + 1))
        expect(overflow.valid).toBe(false)
        expect(overflow.error).toContain('500')
    });
})

describe('validateDrawing', () => {
    const stroke = { color: '#111111', size: 4, opacity: 1, points: [[1, 2], [3, 4]] }

    it('принимает непустой массив штрихов и очищает его', () => {
        const result = validateDrawing([stroke, { points: [] }])
        expect(result.valid).toBe(true)
        expect(result.strokes).toHaveLength(1)
        expect(result.strokes[0]).toEqual(stroke)
    });

    it('отклоняет пустой рисунок и превышение лимита штрихов', () => {
        expect(validateDrawing([]).valid).toBe(false)
        expect(validateDrawing(null).valid).toBe(false)
        expect(validateDrawing([{ points: [] }]).valid).toBe(false)

        const tooMany = validateDrawing(
            Array.from({ length: MAX_STROKES + 1 }, () => stroke)
        )
        expect(tooMany.valid).toBe(false)
        expect(tooMany.error).toContain(String(MAX_STROKES))
    });
})

describe('participantsToActors', () => {
    it('превращает выбранных учеников в акторов бэкенда', () => {
        expect(
            participantsToActors([
                { id: 'student-12', name: 'Иван' },
                { id: 'staff-3', name: 'Мария' }
            ])
        ).toEqual([
            { actor_type: 'student', actor_id: 12 },
            { actor_type: 'staff', actor_id: 3 }
        ])
    });

    it('пропускает гостей, дубликаты и мусорные id', () => {
        expect(
            participantsToActors([
                { id: 'guest-abc', name: 'Гость' },
                { id: 'student-5', name: 'Пётр' },
                { id: 'student-5', name: 'Пётр' },
                { id: 'student-', name: 'Без id' },
                null
            ])
        ).toEqual([{ actor_type: 'student', actor_id: 5 }])
        expect(participantsToActors(null)).toEqual([])
    });
})