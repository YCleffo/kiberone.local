const MAIN_COLOR = 'var(--main-color)'
const LIGHT_COLOR = 'var(--white)'
const DARK_LUMINANCE_THRESHOLD = 0.18
const parseRgbColor = (value) => {
    if (!value) return null
    const match = value.match(
        /rgba?\(\s*(\d+(?:\.\d+)?)\s*[, ]\s*(\d+(?:\.\d+)?)\s*[, ]\s*(\d+(?:\.\d+)?)(?:\s*[,/]\s*(\d+(?:\.\d+)?))?\s*\)/i
    )
    if (!match) return null
    return {
        r: Number(match[1]),
        g: Number(match[2]),
        b: Number(match[3]),
        a: match[4] !== undefined ? Number(match[4]) : 1
    }
}
const getLuminance = (r, g, b) => {
    const toLinear = (value) => {
        const channel = value / 255
        return channel <= 0.03928
            ? channel / 12.92
            : Math.pow((channel + 0.055) / 1.055, 2.4)
    }
    return (
        0.2126 * toLinear(r) +
        0.7152 * toLinear(g) +
        0.0722 * toLinear(b)
    )
}
const getEffectiveBackgroundColor = (element) => {
    let node = element
    while (node && node !== document.documentElement) {
        const backgroundColor = window.getComputedStyle(node).backgroundColor
        const color = parseRgbColor(backgroundColor)
        if (color && color.a > 0.05) {
            return color
        }
        node = node.parentElement
    }
    return parseRgbColor(
        window.getComputedStyle(document.body).backgroundColor
    )
}
const resolveAdaptiveColor = (color) => {
    if (!color) return MAIN_COLOR
    const luminance = getLuminance(
        color.r,
        color.g,
        color.b
    )
    return luminance < DARK_LUMINANCE_THRESHOLD
        ? LIGHT_COLOR
        : MAIN_COLOR
}
export const getAdaptivePointerColorFromElement = (element) => {
    if (!(element instanceof Element)) {
        return MAIN_COLOR
    }
    return resolveAdaptiveColor(
        getEffectiveBackgroundColor(element)
    )
}
export const getAdaptivePointerColor = (x, y) => {
    const element = document.elementFromPoint(x, y)
    if (!element) {
        return MAIN_COLOR
    }
    return getAdaptivePointerColorFromElement(element)
}
