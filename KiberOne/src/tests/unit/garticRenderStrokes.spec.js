import { describe, expect, it, vi } from 'vitest'
import {
    DRAWING_HEIGHT,
    DRAWING_WIDTH,
    clearCanvas,
    distanceToSegment,
    findStrokeIndexAtPoint,
    isPointNearStroke,
    normalizeStroke,
    parseStrokes,
    renderStroke,
    renderStrokes,
    serializeStrokes,
    toLogicalPoint
} from '@/features/gartic/public/renderStrokes.js'

const createCtx = () => ({
    save: vi.fn(),
    restore: vi.fn(),
    beginPath: vi.fn(),
    moveTo: vi.fn(),
    lineTo: vi.fn(),
    stroke: vi.fn(),
    arc: vi.fn(),
    fill: vi.fn(),
    clearRect: vi.fn()
})

describe('renderStrokes: преобразование координат', () => {
    it('масштабирует координаты указателя из CSS-пикселей в логические', () => {
        const rect = { left: 0, top: 0, width: 450, height: 250 }
        expect(toLogicalPoint(rect, 225, 125)).toEqual([450, 250])
        expect(toLogicalPoint(rect, 0, 0)).toEqual([0, 0])
        expect(toLogicalPoint(rect, 450, 250)).toEqual([DRAWING_WIDTH, DRAWING_HEIGHT])
    });

    it('учитывает смещение канваса на странице', () => {
        const rect = { left: 10, top: 20, width: DRAWING_WIDTH, height: DRAWING_HEIGHT }
        expect(toLogicalPoint(rect, 110, 270)).toEqual([100, 250])
    });

    it('обрезает точки за пределами канваса', () => {
        const rect = { left: 0, top: 0, width: 900, height: 500 }
        expect(toLogicalPoint(rect, -50, -50)).toEqual([0, 0])
        expect(toLogicalPoint(rect, 5000, 5000)).toEqual([DRAWING_WIDTH, DRAWING_HEIGHT])
    });

    it('не делит на ноль для канваса с нулевым размером', () => {
        const rect = { left: 5, top: 5, width: 0, height: 0 }
        expect(toLogicalPoint(rect, 25, 35)).toEqual([20, 30])
    });
})

describe('renderStrokes: очистка и нормализация', () => {
    it('приводит штрих к валидному виду с клипом параметров', () => {
        const stroke = normalizeStroke({
            size: 500,
            opacity: 2,
            points: [
                [10.04, 20.06],
                ['NaN', 1],
                [30, 40]
            ]
        })
        expect(stroke).toEqual({
            color: '#111111',
            size: 200,
            opacity: 1,
            points: [
                [10, 20.1],
                [30, 40]
            ]
        })
    });

    it('клипрует opacity снизу и отбрасывает штрих без точек', () => {
        expect(normalizeStroke({ opacity: 0, points: [[1, 2]] }).opacity).toBe(0.05)
        expect(normalizeStroke({ points: [] })).toBeNull()
        expect(normalizeStroke(null)).toBeNull()
    });

    it('parseStrokes читает JSON-строку и массив, отбрасывая мусор', () => {
        const valid = [{ color: '#e03131', size: 3, opacity: 0.8, points: [[1, 2], [3, 4]] }]
        expect(parseStrokes(JSON.stringify(valid))).toEqual(valid)
        expect(parseStrokes(valid)).toEqual(valid)
        expect(parseStrokes('{' + JSON.stringify(valid))).toEqual([])
        expect(parseStrokes('')).toEqual([])
        expect(parseStrokes(null)).toEqual([])
        expect(parseStrokes({ points: [[1, 2]] })).toEqual([])
        expect(parseStrokes([{ points: [] }, valid[0]])).toEqual(valid)
    });

    it('serializeStrokes даёт обратимую JSON-строку', () => {
        const strokes = parseStrokes([{ color: '#1c7ed6', size: 5, opacity: 1, points: [[7, 8]] }])
        expect(parseStrokes(serializeStrokes(strokes))).toEqual(strokes)
        expect(parseStrokes(serializeStrokes([]))).toEqual([])
    });
})

describe('renderStrokes: ластик и геометрия', () => {
    it('distanceToSegment измеряет расстояние до отрезка', () => {
        expect(distanceToSegment(5, 0, 0, 0, 10, 0)).toBe(0)
        expect(distanceToSegment(5, 4, 0, 0, 10, 0)).toBe(4)
        expect(distanceToSegment(-3, 4, 0, 0, 0, 0)).toBe(5)
        expect(distanceToSegment(3, 4, 0, 0, 0, 0)).toBe(5)
    });

    it('isPointNearStroke находит штрих рядом с курсором', () => {
        const stroke = { points: [[0, 0], [100, 0]] }
        expect(isPointNearStroke(50, 5, stroke, 10)).toBe(true)
        expect(isPointNearStroke(50, 50, stroke, 10)).toBe(false)
        expect(isPointNearStroke(0, 0, { points: [[0, 0]] }, 5)).toBe(true)
        expect(isPointNearStroke(50, 50, { points: [] })).toBe(false)
    });

    it('findStrokeIndexAtPoint возвращает индекс первого подходящего штриха', () => {
        const strokes = [
            { points: [[0, 0], [10, 0]] },
            { points: [[100, 100], [110, 100]] }
        ]
        expect(findStrokeIndexAtPoint(strokes, 5, 2, 6)).toBe(0)
        expect(findStrokeIndexAtPoint(strokes, 105, 102, 6)).toBe(1)
        expect(findStrokeIndexAtPoint(strokes, 500, 500, 6)).toBe(-1)
    });
})

describe('renderStrokes: отрисовка на canvas', () => {
    it('рисует линейный штрих с цветом, толщиной и прозрачностью', () => {
        const ctx = createCtx()
        renderStroke(ctx, {
            color: '#e03131',
            size: 6,
            opacity: 0.5,
            points: [
                [0, 0],
                [10, 20],
                [30, 40]
            ]
        })
        expect(ctx.save).toHaveBeenCalled()
        expect(ctx.restore).toHaveBeenCalled()
        expect(ctx.strokeStyle).toBe('#e03131')
        expect(ctx.lineWidth).toBe(6)
        expect(ctx.globalAlpha).toBe(0.5)
        expect(ctx.lineCap).toBe('round')
        expect(ctx.lineJoin).toBe('round')
        expect(ctx.moveTo).toHaveBeenCalledWith(0, 0)
        expect(ctx.lineTo).toHaveBeenCalledTimes(2)
        expect(ctx.lineTo).toHaveBeenLastCalledWith(30, 40)
        expect(ctx.stroke).toHaveBeenCalledTimes(1)
    });

    it('одиночную точку рисует кругом', () => {
        const ctx = createCtx()
        renderStroke(ctx, { color: '#111111', size: 8, opacity: 1, points: [[12, 13]] })
        expect(ctx.arc).toHaveBeenCalledWith(12, 13, 4, 0, Math.PI * 2)
        expect(ctx.fill).toHaveBeenCalledTimes(1)
        expect(ctx.stroke).not.toHaveBeenCalled()
    });

    it('renderStrokes обходит массив и clearCanvas очищает логическую область', () => {
        const ctx = createCtx()
        renderStrokes(ctx, [
            { color: '#111111', size: 2, opacity: 1, points: [[0, 0], [1, 1]] },
            { color: '#e03131', size: 2, opacity: 1, points: [[2, 2], [3, 3]] },
            null
        ])
        expect(ctx.stroke).toHaveBeenCalledTimes(2)
        clearCanvas(ctx)
        expect(ctx.clearRect).toHaveBeenCalledWith(0, 0, DRAWING_WIDTH, DRAWING_HEIGHT)
    });

    it('игнорирует невалидный контекст и не-массив', () => {
        expect(() => renderStrokes(null, [{ points: [[0, 0]] }])).not.toThrow()
        expect(() => renderStrokes(createCtx(), null)).not.toThrow()
    });
})