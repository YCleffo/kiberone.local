import { formatDuration } from '@/features/media/lib/format.js'
import { clampNumber, clampUnit } from '@/shared/lib/math/number.js'

export function parsePixelValue(value, fallback = 0) {
    const numeric = Number.parseFloat(String(value || '').trim())
    if (!Number.isFinite(numeric)) return fallback
    return numeric
}

export function readCssColor(style, variableName, fallback = '') {
    const raw = style?.getPropertyValue?.(variableName)
    const value = typeof raw === 'string' ? raw.trim() : ''
    return value || fallback
}

export function readCssColorList(style, variableNames, fallback = '') {
    const list = Array.isArray(variableNames) ? variableNames : [variableNames]
    for (let index = 0; index < list.length; index += 1) {
        const name = String(list[index] || '').trim()
        if (!name) continue
        const color = readCssColor(style, name, '')
        if (color) return color
    }
    return fallback
}

export function parseHexColor(color) {
    const match = String(color || '')
        .trim()
        .match(/^#([0-9a-f]{3,8})$/i)
    if (!match) return null
    const hex = match[1]
    if (hex.length === 3 || hex.length === 4) {
        return {
            r: Number.parseInt(hex[0] + hex[0], 16),
            g: Number.parseInt(hex[1] + hex[1], 16),
            b: Number.parseInt(hex[2] + hex[2], 16)
        }
    }
    if (hex.length >= 6) {
        return {
            r: Number.parseInt(hex.slice(0, 2), 16),
            g: Number.parseInt(hex.slice(2, 4), 16),
            b: Number.parseInt(hex.slice(4, 6), 16)
        }
    }
    return null
}

export function parseRgbColor(color) {
    const normalized = String(color || '')
        .trim()
        .replace(/\s+/g, ' ')
    const rgbaMatch = normalized.match(/^rgba?\((.+)\)$/i)
    if (!rgbaMatch) return null
    const raw = rgbaMatch[1].trim()
    const hasSlash = raw.includes('/')
    let channels
    if (hasSlash) {
        const [rgbPart] = raw.split('/')
        channels = rgbPart
            .trim()
            .split(/\s+/)
            .map((value) => Number.parseFloat(value))
    } else if (raw.includes(',')) {
        channels = raw.split(',').map((value) => Number.parseFloat(value.trim()))
    } else {
        channels = raw.split(/\s+/).map((value) => Number.parseFloat(value))
    }
    if (channels.length < 3) return null
    return {
        r: clampNumber(Math.round(channels[0]), 0, 255),
        g: clampNumber(Math.round(channels[1]), 0, 255),
        b: clampNumber(Math.round(channels[2]), 0, 255)
    }
}

export function withAlpha(color, alpha, fallback = '') {
    const parsed = parseHexColor(color) || parseRgbColor(color)
    if (!parsed) return fallback
    const safeAlpha = clampNumber(Number(alpha), 0, 1)
    return `rgba(${parsed.r}, ${parsed.g}, ${parsed.b}, ${safeAlpha})`
}

export function drawRoundedRectPath(ctx, x, y, width, height, radius) {
    if (!ctx) return
    if (typeof ctx.arcTo !== 'function') {
        ctx.beginPath()
        ctx.rect(x, y, width, height)
        ctx.closePath()
        return
    }
    const safeRadius = Math.max(0, Math.min(radius, height / 2, width / 2))
    ctx.beginPath()
    ctx.moveTo(x + safeRadius, y)
    ctx.arcTo(x + width, y, x + width, y + height, safeRadius)
    ctx.arcTo(x + width, y + height, x, y + height, safeRadius)
    ctx.arcTo(x, y + height, x, y, safeRadius)
    ctx.arcTo(x, y, x + width, y, safeRadius)
    ctx.closePath()
}

export function formatClock(seconds, options = {}) {
    return formatDuration(seconds, options)
}

export function normalizeUnitArray(values) {
    const source = Array.isArray(values) ? values : []
    return source.map((value) => clampUnit(Number(value))).filter((value) => Number.isFinite(value))
}

export function peakSampleArray(values, targetCount, { clampToUnit = false } = {}) {
    const source = Array.isArray(values)
        ? values.map((value) => Number(value)).filter((value) => Number.isFinite(value))
        : []
    const target = Math.max(1, Math.floor(Number(targetCount || 1)))
    if (!source.length) return []
    if (source.length <= target) {
        return clampToUnit ? source.map((value) => clampUnit(value)) : source.slice()
    }
    const sampled = []
    const step = source.length / target
    for (let i = 0; i < target; i += 1) {
        const start = Math.floor(i * step)
        const end = Math.max(start + 1, Math.floor((i + 1) * step))
        let peak = 0
        for (let j = start; j < end && j < source.length; j += 1) {
            const value = clampToUnit ? clampUnit(source[j]) : source[j]
            if (value > peak) peak = value
        }
        sampled.push(peak)
    }
    return sampled
}

export function interpolateArray(values, targetCount, { clampToUnit = false } = {}) {
    const source = Array.isArray(values)
        ? values.map((value) => Number(value)).filter((value) => Number.isFinite(value))
        : []
    const target = Math.max(1, Math.floor(Number(targetCount || 1)))
    if (!source.length) return []
    if (source.length === target) {
        return clampToUnit ? source.map((value) => clampUnit(value)) : source.slice()
    }
    if (source.length === 1) {
        const value = clampToUnit ? clampUnit(source[0]) : source[0]
        return Array.from({ length: target }, () => value)
    }
    const span = source.length - 1
    const interpolated = []
    for (let index = 0; index < target; index += 1) {
        const ratio = target > 1 ? index / (target - 1) : 0
        const sourceIndex = ratio * span
        const left = Math.floor(sourceIndex)
        const right = Math.min(span, left + 1)
        const mix = sourceIndex - left
        const leftValue = clampToUnit ? clampUnit(source[left]) : source[left]
        const rightValue = clampToUnit ? clampUnit(source[right]) : source[right]
        const value = leftValue + (rightValue - leftValue) * mix
        interpolated.push(clampToUnit ? clampUnit(value) : value)
    }
    return interpolated
}
