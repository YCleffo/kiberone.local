export function clampNumber(value, minValue, maxValue) {
    const numeric = Number(value)
    const min = Number(minValue)
    const max = Number(maxValue)
    if (!Number.isFinite(numeric)) return Number.isFinite(min) ? min : 0
    if (!Number.isFinite(min) || !Number.isFinite(max)) return numeric
    if (max < min) return min
    return Math.max(min, Math.min(max, numeric))
}

export function clampUnit(value) {
    return clampNumber(value, 0, 1)
}
