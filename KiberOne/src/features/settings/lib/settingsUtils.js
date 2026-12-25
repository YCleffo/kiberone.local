import { DEFAULT_ACCENT } from '@/shared/theme/palette.js'

export function getSettingsSliderProgress(value, min, max) {
    const span = Number(max) - Number(min)
    if (!Number.isFinite(span) || span <= 0) return 0
    const numeric = Number(value)
    if (!Number.isFinite(numeric)) return 0
    return Math.max(0, Math.min(100, ((numeric - Number(min)) / span) * 100))
}

export function normalizeSettingsColorHex(raw, fallback = DEFAULT_ACCENT) {
    const value = String(raw || '').trim()
    const short = value.match(/^#([0-9a-f]{3})$/i)
    if (short) {
        return `#${short[1].split('').map((char) => char + char).join('').toLowerCase()}`
    }
    if (/^#[0-9a-f]{6}$/i.test(value)) return value.toLowerCase()
    const rgb = value.match(/rgba?\(([^)]+)\)/i)
    if (rgb) {
        const channels = rgb[1].split(',').map((channel) => Number.parseFloat(channel.trim()))
        if (channels.length >= 3 && channels.slice(0, 3).every(Number.isFinite)) {
            const toHex = (channel) =>
                Math.round(Math.max(0, Math.min(255, channel)))
                    .toString(16)
                    .padStart(2, '0')
            return `#${toHex(channels[0])}${toHex(channels[1])}${toHex(channels[2])}`
        }
    }
    return fallback
}
