/**
 * Общие утилиты рендера штрихов Gartic Phone.
 *
 * Рисунок — массив штрихов [{ color, size, opacity, points: [[x, y], ...] }].
 * Координаты штрихов хранятся в логических пикселях канваса (DRAWING_WIDTH ×
 * DRAWING_HEIGHT); CSS может масштабировать канвас, поэтому координаты указателя
 * пересчитываются через toLogicalPoint. Модуль не зависит от Vue и используется
 * и комнатой, и финальными reveal-цепочками.
 */

export const DRAWING_WIDTH = 900
export const DRAWING_HEIGHT = 500
export const DEFAULT_STROKE_COLOR = '#111111'
export const ERASER_RADIUS = 18

const clamp = (value, min, max) => Math.min(max, Math.max(min, value))

const round1 = (value) => Math.round(value * 10) / 10

const toFiniteNumber = (value, fallback) => {
    const parsed = Number(value)
    return Number.isFinite(parsed) ? parsed : fallback
}

/**
 * Приводит штрих к чистому виду: цвет по умолчанию, size 1..200,
 * opacity 0.05..1, точки — только числовые пары. Возвращает null,
 * если валидных точек нет.
 */
export function normalizeStroke(stroke) {
    if (!stroke || typeof stroke !== 'object') return null
    const rawPoints = Array.isArray(stroke.points) ? stroke.points : []
    const points = []
    for (const point of rawPoints) {
        if (!Array.isArray(point) || point.length < 2) continue
        const x = Number(point[0])
        const y = Number(point[1])
        if (!Number.isFinite(x) || !Number.isFinite(y)) continue
        points.push([round1(x), round1(y)])
    }
    if (points.length === 0) return null
    return {
        color:
            typeof stroke.color === 'string' && stroke.color.trim()
                ? stroke.color
                : DEFAULT_STROKE_COLOR,
        size: clamp(toFiniteNumber(stroke.size, 4), 1, 200),
        opacity: clamp(toFiniteNumber(stroke.opacity, 1), 0.05, 1),
        points
    }
}

/**
 * Разбирает рисунок из JSON-строки или массива в чистый массив штрихов.
 * Невалидные данные (битый JSON, не массив, штрихи без точек) отбрасываются.
 */
export function parseStrokes(raw) {
    let value = raw
    if (typeof value === 'string') {
        const text = value.trim()
        if (!text) return []
        try {
            value = JSON.parse(text)
        } catch {
            return []
        }
    }
    if (!Array.isArray(value)) return []
    return value.map(normalizeStroke).filter(Boolean)
}

/** Сериализует штрихи обратно в JSON-строку (для отправки на сервер). */
export function serializeStrokes(strokes) {
    const clean = (Array.isArray(strokes) ? strokes : [])
        .map(normalizeStroke)
        .filter(Boolean)
    return JSON.stringify(clean)
}

/**
 * Пересчитывает координаты указателя (clientX/clientY) в логические пиксели
 * канваса с учётом CSS-масштабирования и границ отрисовки.
 */
export function toLogicalPoint(rect, clientX, clientY, width = DRAWING_WIDTH, height = DRAWING_HEIGHT) {
    const rectWidth = Number(rect?.width) || 0
    const rectHeight = Number(rect?.height) || 0
    const scaleX = rectWidth > 0 ? width / rectWidth : 1
    const scaleY = rectHeight > 0 ? height / rectHeight : 1
    const x = clamp((Number(clientX) - (Number(rect?.left) || 0)) * scaleX, 0, width)
    const y = clamp((Number(clientY) - (Number(rect?.top) || 0)) * scaleY, 0, height)
    return [round1(x), round1(y)]
}

/** Расстояние от точки до отрезка [ax, ay] — [bx, by]. */
export function distanceToSegment(px, py, ax, ay, bx, by) {
    const dx = bx - ax
    const dy = by - ay
    const lengthSquared = dx * dx + dy * dy
    if (lengthSquared === 0) return Math.hypot(px - ax, py - ay)
    const t = clamp(((px - ax) * dx + (py - ay) * dy) / lengthSquared, 0, 1)
    return Math.hypot(px - (ax + t * dx), py - (ay + t * dy))
}

/** Проходит ли точка рядом со штрихом (близко к любой его вершине или отрезку). */
export function isPointNearStroke(x, y, stroke, radius = ERASER_RADIUS) {
    const points = Array.isArray(stroke?.points) ? stroke.points : []
    if (points.length === 0) return false
    if (points.length === 1) return Math.hypot(x - points[0][0], y - points[0][1]) <= radius
    for (let index = 0; index < points.length - 1; index += 1) {
        const [ax, ay] = points[index]
        const [bx, by] = points[index + 1]
        if (distanceToSegment(x, y, ax, ay, bx, by) <= radius) return true
    }
    return false
}

/** Индекс первого штриха рядом с точкой или -1 (для ластика). */
export function findStrokeIndexAtPoint(strokes, x, y, radius = ERASER_RADIUS) {
    const list = Array.isArray(strokes) ? strokes : []
    return list.findIndex((stroke) => isPointNearStroke(x, y, stroke, radius))
}

/** Полностью очищает канвас. */
export function clearCanvas(ctx, width = DRAWING_WIDTH, height = DRAWING_HEIGHT) {
    ctx?.clearRect(0, 0, width, height)
}

/** Рисует один штрих (линия либо точка-кружок для одиночной точки). */
export function renderStroke(ctx, stroke) {
    const normalized = normalizeStroke(stroke)
    if (!normalized) return
    const { color, size, opacity, points } = normalized
    ctx.save()
    ctx.globalAlpha = opacity
    ctx.strokeStyle = color
    ctx.fillStyle = color
    ctx.lineWidth = size
    ctx.lineCap = 'round'
    ctx.lineJoin = 'round'
    if (points.length === 1) {
        ctx.beginPath()
        ctx.arc(points[0][0], points[0][1], size / 2, 0, Math.PI * 2)
        ctx.fill()
    } else {
        ctx.beginPath()
        ctx.moveTo(points[0][0], points[0][1])
        for (let index = 1; index < points.length; index += 1) {
            ctx.lineTo(points[index][0], points[index][1])
        }
        ctx.stroke()
    }
    ctx.restore()
}

/** Рисует все штрихи массива на контекст 2D. */
export function renderStrokes(ctx, strokes) {
    if (!ctx || !Array.isArray(strokes)) return
    for (const stroke of strokes) renderStroke(ctx, stroke)
}