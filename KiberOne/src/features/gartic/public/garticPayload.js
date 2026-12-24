/**
 * Валидация и подготовка payload'ов действий Gartic Phone:
 * текст задания (1..500 символов), рисунок (непустой массив штрихов)
 * и список игроков из GameParticipantPicker в акторов для бэкенда.
 */

import { normalizeStroke } from './renderStrokes.js'

export const TASK_TEXT_MIN_LENGTH = 1
export const TASK_TEXT_MAX_LENGTH = 500
export const MAX_STROKES = 600

const codePoints = (value) => Array.from(String(value ?? '')).length

/**
 * Проверяет текст задания. Возвращает { valid, text, error }:
 * text — обрезанный текст, error — сообщение на русском (пустая строка, если всё ок).
 */
export function validateTaskText(value) {
    const text = String(value ?? '').trim()
    if (codePoints(text) < TASK_TEXT_MIN_LENGTH) {
        return { valid: false, text, error: 'Введите текст задания.' }
    }
    if (codePoints(text) > TASK_TEXT_MAX_LENGTH) {
        return {
            valid: false,
            text,
            error: `Текст должен быть не длиннее ${TASK_TEXT_MAX_LENGTH} символов.`
        }
    }
    return { valid: true, text, error: '' }
}

/**
 * Проверяет рисунок перед отправкой. Возвращает { valid, strokes, error },
 * где strokes — очищенный массив штрихов (для отправки бэкенду).
 */
export function validateDrawing(value) {
    const raw = Array.isArray(value) ? value : []
    const strokes = raw.map(normalizeStroke).filter(Boolean)
    if (strokes.length === 0) {
        return { valid: false, strokes: [], error: 'Сделайте хотя бы один штрих.' }
    }
    if (strokes.length > MAX_STROKES) {
        return {
            valid: false,
            strokes,
            error: `Слишком много штрихов (максимум ${MAX_STROKES}).`
        }
    }
    return { valid: true, strokes, error: '' }
}

/**
 * Превращает выбранных в GameParticipantPicker участников
 * ({ id: 'student-12' | 'staff-3' | 'guest-…', name }) в акторов бэкенда
 * ({ actor_type, actor_id }). Гостей бэкенд не принимает — они пропускаются.
 */
export function participantsToActors(participants) {
    const actors = []
    const list = Array.isArray(participants) ? participants : []
    for (const person of list) {
        const match = /^(student|staff)-(\d+)$/u.exec(String(person?.id ?? ''))
        if (!match) continue
        const actorId = Number(match[2])
        if (!(actorId > 0)) continue
        const duplicate = actors.some(
            (actor) => actor.actor_type === match[1] && actor.actor_id === actorId
        )
        if (duplicate) continue
        actors.push({ actor_type: match[1], actor_id: actorId })
    }
    return actors
}