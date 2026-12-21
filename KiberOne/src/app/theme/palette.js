export const DEFAULT_ACCENT = '#2260ff'
const DEFAULT_BACKGROUND = '#F6F8FC'

const SURFACE_CONTRAST = {
    min: 0,
    max: 100,
    step: 5,
    defaultValue: 50
}

export const PALETTE_PRESETS = [
    // Platform palette seeds (Monkeytype catalog) — add new palettes here.
    { id: 'mt_9009', label: '9009', accent: '#7FA480', background: '#EEEBE2', mode: 'custom' },
    { id: 'mt_hanok', label: 'Ханок', accent: '#513A2A', background: '#D8D2C3', mode: 'custom' },
    {
        id: 'mt_lil_dragon',
        label: 'Lil Dragon',
        accent: '#8A5BD6',
        background: '#EBE1EF',
        mode: 'custom'
    },
    {
        id: 'mt_rose_pine_dawn',
        label: 'Rosé Pine Dawn',
        accent: '#56949F',
        background: '#FFFAF3',
        mode: 'custom'
    },
    {
        id: 'mt_blueberry',
        label: 'Blueberry',
        accent: '#DF4576',
        background: '#DAE0F5',
        mode: 'custom'
    },
    {
        id: 'mt_vaporwave',
        label: 'Vaporwave',
        accent: '#E368DA',
        background: '#A4A7EA',
        mode: 'custom'
    },
    {
        id: 'mt_matcha_moccha',
        label: 'Matcha Moccha',
        accent: '#7EC160',
        background: '#523525',
        mode: 'custom'
    },
    { id: 'mt_bento', label: 'Bento', accent: '#FF7A90', background: '#2D394D', mode: 'custom' },
    { id: 'mt_nord', label: 'Nord', accent: '#88C0D0', background: '#242933', mode: 'custom' },
    { id: 'mt_8008', label: '8008', accent: '#F44C7F', background: '#333A45', mode: 'custom' },
    {
        id: 'mt_dracula',
        label: 'Dracula',
        accent: '#BD93F9',
        background: '#282A36',
        mode: 'custom'
    },
    { id: 'mt_serika', label: 'Serika', accent: '#E2B714', background: '#323437', mode: 'custom' },
    {
        id: 'stride',
        label: 'Stride',
        accent: '#5F7377',
        background: '#F6F6F6',
        foreground: '#000000',
        mode: 'custom',
        preserveAccent: true
    },
    {
        id: 'lavender_lemon',
        label: 'Лаванда и лимон',
        accent: '#A8A3F4',
        background: '#EDEFEF',
        secondary: '#F9EE9D',
        foreground: '#222039',
        mode: 'custom',
        preserveAccent: true
    },
    {
        id: 'blue_honey',
        label: 'Голубой мёд',
        accent: '#F1C342',
        background: '#FAF5EE',
        secondary: '#A2C2D0',
        foreground: '#153143',
        wave: '#A2C2D0',
        mode: 'custom',
        preserveAccent: true
    },
    {
        id: 'aqua_splash',
        label: 'Aqua Splash',
        accent: '#77DDE7',
        background: '#F8F4E8',
        secondary: '#FFBD82',
        foreground: '#173443',
        mode: 'custom',
        preserveAccent: true
    },
    {
        id: 'aqua_coral',
        label: 'Aqua Coral',
        accent: '#FF8882',
        background: '#FFF1EA',
        secondary: '#77DDE7',
        foreground: '#203446',
        wave: '#77DDE7',
        mode: 'custom',
        preserveAccent: true
    },
    {
        id: 'aqua_lilac',
        label: 'Aqua Lilac',
        accent: '#C8A2CA',
        background: '#F5F0F6',
        secondary: '#77DDE7',
        foreground: '#302D4C',
        wave: '#77DDE7',
        mode: 'custom',
        preserveAccent: true
    }
]

const CUSTOM_THEME_PRESETS = [
    { themeId: 'mt9009', presetId: 'mt_9009', label: '9009' },
    { themeId: 'hanok', presetId: 'mt_hanok', label: 'Ханок' },
    { themeId: 'lilDragon', presetId: 'mt_lil_dragon', label: 'Lil Dragon' },
    { themeId: 'rosePineDawn', presetId: 'mt_rose_pine_dawn', label: 'Rosé Pine Dawn' },
    { themeId: 'blueberry', presetId: 'mt_blueberry', label: 'Blueberry' },
    { themeId: 'vaporwave', presetId: 'mt_vaporwave', label: 'Vaporwave' },
    { themeId: 'matchaMoccha', presetId: 'mt_matcha_moccha', label: 'Matcha Moccha' },
    { themeId: 'bento', presetId: 'mt_bento', label: 'Bento' },
    { themeId: 'nord', presetId: 'mt_nord', label: 'Nord' },
    { themeId: 'mt8008', presetId: 'mt_8008', label: '8008' },
    { themeId: 'dracula', presetId: 'mt_dracula', label: 'Dracula' },
    { themeId: 'serika', presetId: 'mt_serika', label: 'Serika' },
    { themeId: 'stride', presetId: 'stride', label: 'Stride' },
    { themeId: 'lavenderLemon', presetId: 'lavender_lemon', label: 'Лаванда и лимон' },
    { themeId: 'blueHoney', presetId: 'blue_honey', label: 'Голубой мёд' },
    { themeId: 'aquaSplash', presetId: 'aqua_splash', label: 'Aqua Splash' },
    { themeId: 'aquaCoral', presetId: 'aqua_coral', label: 'Aqua Coral' },
    { themeId: 'aquaLilac', presetId: 'aqua_lilac', label: 'Aqua Lilac' }
]

export const THEME_OPTIONS = Object.freeze([
    { value: 'light', label: 'Светлая', icon: 'sun' },
    { value: 'dark', label: 'Темная', icon: 'moon' },
    { value: 'darkPurple', label: 'Красная', icon: 'theme-red' },
    ...CUSTOM_THEME_PRESETS.map(({ themeId, label }) => ({
        value: themeId,
        label,
        icon: 'palette'
    }))
])

const THEME_PALETTES = {
    light: {
        colorMode: 'default',
        accentColor: DEFAULT_ACCENT,
        backgroundColor: DEFAULT_BACKGROUND
    },
    dark: { colorMode: 'default', accentColor: '#A8C3FF', backgroundColor: '#101A2E' },
    darkPurple: {
        colorMode: 'default',
        accentColor: '#9C1F49',
        backgroundColor: DEFAULT_BACKGROUND
    },
    ...Object.fromEntries(
        CUSTOM_THEME_PRESETS.map(({ themeId, presetId }) => [
            themeId,
            { colorMode: 'custom', ...paletteById(presetId) }
        ])
    )
}

function paletteById(id) {
    const preset = PALETTE_PRESETS.find((item) => item.id === id)
    if (!preset) return null
    return {
        accent: preset.accent,
        background: preset.background,
        mode: preset.mode,
        foreground: preset.foreground,
        secondary: preset.secondary,
        wave: preset.wave,
        preserveAccent: preset.preserveAccent
    }
}

function normalizeHex(input, fallback = DEFAULT_ACCENT) {
    if (typeof input !== 'string') return fallback
    const value = input.trim()
    if (/^#[\da-f]{3}$/i.test(value)) {
        return (
            '#' +
            [...value.slice(1)]
                .map((digit) => digit.repeat(2))
                .join('')
                .toUpperCase()
        )
    }
    return /^#[\da-f]{6}$/i.test(value) ? value.toUpperCase() : fallback
}

function hexToRgb(hex) {
    const value = Number.parseInt(normalizeHex(hex).slice(1), 16)
    return { r: (value >>> 16) & 255, g: (value >>> 8) & 255, b: value & 255 }
}

function rgbToHex({ r, g, b }) {
    return (
        '#' +
        [r, g, b]
            .map((channel) =>
                Math.round(Math.max(0, Math.min(255, channel)))
                    .toString(16)
                    .padStart(2, '0')
            )
            .join('')
            .toUpperCase()
    )
}

export function mix(hexA, hexB, weightA) {
    const a = hexToRgb(hexA)
    const b = hexToRgb(hexB)
    const weight = Math.max(0, Math.min(1, weightA))
    return rgbToHex({
        r: a.r * weight + b.r * (1 - weight),
        g: a.g * weight + b.g * (1 - weight),
        b: a.b * weight + b.b * (1 - weight)
    })
}

function withAlpha(hex, alpha) {
    const { r, g, b } = hexToRgb(hex)
    return `rgba(${r}, ${g}, ${b}, ${Math.max(0, Math.min(1, alpha)).toFixed(2)})`
}

function relativeLuminance(hex) {
    const { r, g, b } = hexToRgb(hex)
    const channel = (value) => {
        const normalized = value / 255
        return normalized <= 0.03928
            ? normalized / 12.92
            : Math.pow((normalized + 0.055) / 1.055, 2.4)
    }
    return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b)
}

export function contrastRatio(hexA, hexB) {
    const first = relativeLuminance(hexA)
    const second = relativeLuminance(hexB)
    const lighter = Math.max(first, second)
    const darker = Math.min(first, second)
    return (lighter + 0.05) / (darker + 0.05)
}

function accessibleOnColor(backgroundHex) {
    const whiteContrast = contrastRatio(backgroundHex, '#FFFFFF')
    const darkContrast = contrastRatio(backgroundHex, '#0B1020')
    if (whiteContrast < 4.5 && darkContrast < 4.5) return '#000000'
    return whiteContrast >= darkContrast ? '#FFFFFF' : '#0B1020'
}

function ensureTextContrast(foregroundHex, backgroundHex, minRatio = 4.6) {
    if (contrastRatio(foregroundHex, backgroundHex) >= minRatio) return foregroundHex
    const target =
        contrastRatio('#FFFFFF', backgroundHex) >= contrastRatio('#000000', backgroundHex)
            ? '#FFFFFF'
            : '#000000'
    let candidate
    for (let step = 1; step <= 16; step += 1) {
        candidate = mix(target, foregroundHex, step / 16)
        if (contrastRatio(candidate, backgroundHex) >= minRatio) return candidate
    }
    return target
}

function ensureUiContrast(foregroundHex, backgroundHex, minRatio = 3.1) {
    return ensureTextContrast(foregroundHex, backgroundHex, minRatio)
}

function contrastSurface(surfaces, dark) {
    return surfaces.reduce((hardest, next) => {
        const delta = relativeLuminance(next) - relativeLuminance(hardest)
        return (dark ? delta > 0 : delta < 0) ? next : hardest
    })
}

function constrainLuminance(color, target, limit) {
    const darken = target === '#000000'
    for (let step = 0; step < 32; step += 1) {
        const candidate = mix(color, target, 1 - step / 32)
        const luminance = relativeLuminance(candidate)
        if (darken ? luminance <= limit : luminance >= limit) return candidate
    }
    return target
}

function accentControlColors(accent, isDark, preserveAccent = false) {
    const rawFill = isDark
        ? constrainLuminance(mix(accent, '#FFFFFF', 0.76), '#000000', 0.29)
        : accent
    const fill = isDark || preserveAccent ? rawFill : ensureTextContrast(rawFill, '#FFFFFF', 4.5)
    const text = accessibleOnColor(fill)
    const hover = isDark ? mix(fill, '#FFFFFF', 0.93) : mix(fill, '#000000', 0.86)
    const pressed = mix(fill, '#000000', isDark ? 0.88 : 0.72)
    return {
        fill,
        text,
        hover: ensureTextContrast(hover, text, 4.5),
        pressed: ensureTextContrast(pressed, text, 4.5)
    }
}

const DYNAMIC_THEME_VARS = [
    '--surface-page',
    '--surface-primary',
    '--surface-raised',
    '--surface-control',
    '--surface-subtle',
    '--surface-hover',
    '--surface-selected',
    '--surface-neutral-disabled',
    '--border-color-card',
    '--border-color-input',
    '--border-control',
    '--divider-color',
    '--text-primary',
    '--text-secondary',
    '--text-muted',
    '--interactive-color',
    '--accent-color',
    '--main-color',
    '--blue__white',
    '--white__gray',
    '--focus-ring-color',
    '--text-on-interactive',
    '--text-on-accent',
    '--autofill-surface',
    '--shadow-soft',
    '--shadow-medium',
    '--shadow-strong',
    '--chat-media-tile-bg',
    '--main-color-site',
    '--main-color-site-10',
    '--main-color-site-20',
    '--accent-hover',
    '--accent-pressed',
    '--link',
    '--link-hover',
    ...Array.from({ length: 9 }, (_, index) => `--main-color-mutted-${index + 1}`),
    '--main-color-mutted-95',
    ...Array.from({ length: 7 }, (_, index) => `--blue__white-mutted-${index + 1}`),
    '--legacy-blue-soft',
    '--legacy-accent-soft-05',
    '--legacy-accent-soft-08',
    '--legacy-accent-soft-2',
    '--theme-color-scheme',
    '--theme-wave-color'
]

export function resolveThemePalette(themeId, override = {}) {
    const base = THEME_PALETTES[themeId]
    if (base) {
        if (base.colorMode === 'custom') {
            return {
                colorMode: 'custom',
                accentColor: base.accent,
                backgroundColor: base.background,
                foregroundColor: base.foreground,
                secondaryColor: base.secondary,
                waveColor: base.wave,
                preserveAccent: base.preserveAccent,
                resolvedTheme: relativeLuminance(base.background) < 0.3 ? 'dark' : 'light'
            }
        }
        return {
            colorMode: 'default',
            accentColor: base.accentColor,
            backgroundColor: base.backgroundColor,
            resolvedTheme: themeId === 'dark' ? 'dark' : 'light'
        }
    }

    const accent = normalizeHex(override.accentColor, DEFAULT_ACCENT)
    const background = normalizeHex(override.backgroundColor, DEFAULT_BACKGROUND)
    const mode = override.colorMode === 'default' ? 'default' : 'custom'
    if (mode === 'default') {
        return {
            colorMode: 'default',
            accentColor: accent,
            backgroundColor: background,
            resolvedTheme: override.resolvedTheme === 'dark' ? 'dark' : 'light'
        }
    }
    return {
        colorMode: 'custom',
        accentColor: accent,
        backgroundColor: background,
        resolvedTheme:
            override.resolvedTheme || (relativeLuminance(background) < 0.3 ? 'dark' : 'light')
    }
}

export function buildPaletteTokens({
    colorMode = 'custom',
    accentColor = DEFAULT_ACCENT,
    backgroundColor = DEFAULT_BACKGROUND,
    foregroundColor,
    secondaryColor,
    waveColor,
    preserveAccent = false,
    resolvedTheme = 'light',
    surfaceContrast = SURFACE_CONTRAST.defaultValue
} = {}) {
    const accent = normalizeHex(accentColor, DEFAULT_ACCENT)
    const isDark = resolvedTheme === 'dark'
    const control = accentControlColors(accent, isDark, preserveAccent)

    const p50 = mix(accent, '#FFFFFF', 0.08)
    const p100 = mix(accent, '#FFFFFF', 0.16)
    const p200 = mix(accent, '#FFFFFF', 0.34)
    const p300 = mix(accent, '#FFFFFF', 0.54)
    const p600 = mix(accent, '#000000', 0.86)
    const p700 = mix(accent, '#000000', 0.72)

    const separateBackground = colorMode === 'custom'
    const seed = separateBackground ? normalizeHex(backgroundColor, DEFAULT_BACKGROUND) : accent
    const tone = (darkBase, lightBase, darkWeight, lightWeight) =>
        mix(seed, isDark ? darkBase : lightBase, isDark ? darkWeight : lightWeight)

    const originalBg = separateBackground
        ? constrainLuminance(seed, isDark ? '#000000' : '#FFFFFF', isDark ? 0.038 : 0.67)
        : tone('#0B0B0B', '#F9F9F9', 0.155, 0.2)
    const layerSeed = separateBackground ? originalBg : seed
    const layer = (darkBase, lightBase, darkWeight, lightWeight) =>
        mix(layerSeed, isDark ? darkBase : lightBase, isDark ? darkWeight : lightWeight)

    const originalCard = layer('#202020', '#FFFFFF', 0.19, separateBackground ? 0.57 : 0.1)
    const middle = hexToRgb(mix(originalCard, originalBg, 0.55))
    const separation =
        surfaceContrast <= 50
            ? 0.35 + (surfaceContrast / 50) * 0.65
            : 1 + ((surfaceContrast - 50) / 50) * 0.65
    const tuned = (color) => {
        if (separation === 1) return color
        const { r, g, b } = hexToRgb(color)
        const result = rgbToHex({
            r: middle.r + (r - middle.r) * separation,
            g: middle.g + (g - middle.g) * separation,
            b: middle.b + (b - middle.b) * separation
        })
        return isDark
            ? constrainLuminance(result, '#000000', 0.17)
            : constrainLuminance(result, '#FFFFFF', 0.55)
    }

    const bg = tuned(originalBg)
    const card = tuned(originalCard)
    const surface = tuned(layer('#131313', '#FFFFFF', 0.17, separateBackground ? 0.38 : 0.05))
    const surface2 = tuned(layer('#282828', '#FAFAFA', 0.2, separateBackground ? 0.68 : 0.15))
    const elevated = tuned(layer('#2D2D2D', '#FFFFFF', 0.21, separateBackground ? 0.28 : 0.075))
    const overlay = tuned(layer('#323232', '#FFFFFF', 0.22, separateBackground ? 0.48 : 0.12))
    const surfaceHover = tuned(layer('#383838', '#F7F7F7', 0.23, separateBackground ? 0.8 : 0.22))
    const pageSurfaces = [bg, surface, surface2, surfaceHover, card, elevated, overlay]
    const pageReference = contrastSurface(pageSurfaces, isDark)
    const border = tone('#5A5A5A', '#C6C6C6', 0.21, 0.24)
    const borderStrong = ensureUiContrast(tone('#8A8A8A', '#737373', 0.23, 0.22), pageReference)
    const text1 = ensureTextContrast(
        foregroundColor || tone('#FAFAFA', '#151515', 0.045, 0.1),
        pageReference,
        7
    )
    const text2 = ensureTextContrast(tone('#DBDBDB', '#333333', 0.09, 0.17), pageReference, 5.2)
    const text3 = ensureTextContrast(tone('#BDBDBD', '#515151', 0.14, 0.24), pageReference, 4.6)

    const softSurface = secondaryColor
        ? mix(secondaryColor, surface, 0.26)
        : isDark
        ? constrainLuminance(mix(accent, surface, 0.22), '#000000', 0.165)
        : p50
    const softSurface2 = secondaryColor || (isDark
        ? constrainLuminance(mix(accent, surface, 0.34), '#000000', 0.165)
        : p100)
    const interactionReference = contrastSurface(
        [...pageSurfaces, softSurface, softSurface2],
        isDark
    )
    const accentText = ensureTextContrast(foregroundColor || (isDark ? p300 : p600), interactionReference, 4.6)
    const focusBorder = ensureUiContrast(isDark ? p300 : accent, interactionReference, 3.2)
    const linkHover = ensureTextContrast(isDark ? p200 : p700, pageReference, 4.6)

    const controlRgb = hexToRgb(control.fill)
    const accentRgb = hexToRgb(accentText)
    const mutedTokens = {}
    for (let index = 1; index <= 9; index += 1) {
        const alpha = index / 10
        mutedTokens[`--main-color-mutted-${index}`] =
            `rgba(${controlRgb.r}, ${controlRgb.g}, ${controlRgb.b}, ${alpha})`
        mutedTokens[`--blue__white-mutted-${index}`] =
            `rgba(${accentRgb.r}, ${accentRgb.g}, ${accentRgb.b}, ${alpha})`
    }
    mutedTokens['--main-color-mutted-95'] =
        `rgba(${controlRgb.r}, ${controlRgb.g}, ${controlRgb.b}, 0.95)`
    mutedTokens['--legacy-blue-soft'] = softSurface
    mutedTokens['--legacy-accent-soft-05'] = withAlpha(control.fill, 0.05)
    mutedTokens['--legacy-accent-soft-08'] = withAlpha(control.fill, 0.08)
    mutedTokens['--legacy-accent-soft-2'] = softSurface2

    const darkBase = mix('#0B1020', control.fill, 0.18)
    const successRaw = isDark ? '#34D399' : '#16A34A'
    const warningRaw = isDark ? '#FBBF24' : '#D97706'
    const dangerRaw = isDark ? '#F0A0A0' : '#D96C6C'
    const successText = ensureTextContrast(successRaw, pageReference, 4.6)
    const warningText = ensureTextContrast(warningRaw, pageReference, 4.6)
    const dangerText = ensureTextContrast(dangerRaw, pageReference, 4.6)
    const statusOnAccent = ensureTextContrast(successRaw, control.fill, 4.6)
    const accentCyan = mix(accent, '#00BFFF', 0.65)
    const accentOrange = mix(accent, '#FF9500', 0.65)
    const codeSurface = mix('#0B1220', accent, 0.12)
    const codeText = ensureTextContrast('#F8FAFC', codeSurface, 7)
    const codeMuted = ensureTextContrast('#94A3B8', codeSurface, 4.5)
    const codeAccent = ensureTextContrast(p300, codeSurface, 4.6)
    const blackAlphaBase = isDark ? '#FFFFFF' : '#000000'

    const whiteAlphaTokens = {
        '--white-mutted-03': 0.03,
        '--white-mutted-04': 0.04,
        '--white-mutted-05': 0.05,
        '--white-mutted-06': 0.06,
        '--white-mutted-08': 0.08,
        '--white-mutted-1': 0.1,
        '--white-mutted-12': 0.12,
        '--white-mutted-14': 0.14,
        '--white-mutted-15': 0.15,
        '--white-mutted-16': 0.16,
        '--white-mutted-18': 0.18,
        '--white-mutted-2': 0.2,
        '--white-mutted-22': 0.22,
        '--white-mutted-24': 0.24,
        '--white-mutted-25': 0.25,
        '--white-mutted-26': 0.26,
        '--white-mutted-28': 0.28,
        '--white-mutted-3': 0.3,
        '--white-mutted-4': 0.4,
        '--white-mutted-42': 0.42,
        '--white-mutted-45': 0.45,
        '--white-mutted-5': 0.5,
        '--white-mutted-6': 0.6,
        '--white-mutted-7': 0.7,
        '--white-mutted-8': 0.8,
        '--white-mutted-9': 0.9
    }
    for (const [key, alpha] of Object.entries(whiteAlphaTokens)) {
        mutedTokens[key] = withAlpha('#FFFFFF', alpha)
    }
    for (let index = 1; index <= 9; index += 1) {
        mutedTokens[`--black-mutted-${index}`] = withAlpha(blackAlphaBase, index / 10)
    }
    const blackSolidAlphaTokens = {
        '--black-solid-mutted-04': 0.04,
        '--black-solid-mutted-05': 0.05,
        '--black-solid-mutted-06': 0.06,
        '--black-solid-mutted-08': 0.08,
        '--black-solid-mutted-1': 0.1,
        '--black-solid-mutted-12': 0.12,
        '--black-solid-mutted-15': 0.15,
        '--black-solid-mutted-2': 0.2,
        '--black-solid-mutted-25': 0.25,
        '--black-solid-mutted-28': 0.28,
        '--black-solid-mutted-3': 0.3,
        '--black-solid-mutted-35': 0.35,
        '--black-solid-mutted-4': 0.4,
        '--black-solid-mutted-5': 0.5,
        '--black-solid-mutted-55': 0.55,
        '--black-solid-mutted-6': 0.6
    }
    for (const [key, alpha] of Object.entries(blackSolidAlphaTokens)) {
        mutedTokens[key] = withAlpha(blackAlphaBase, alpha)
    }

    const extendedTokens = {
        '--white': '#FFFFFF',
        '--white-solid': '#FFFFFF',
        '--white-soft': surface2,
        '--white-mute': surface,
        '--black': darkBase,
        '--black-solid': '#000000',
        '--black-soft': mix(darkBase, '#000000', 0.85),
        '--black-mute': mix(darkBase, '#000000', 0.9),
        '--white-mutted': withAlpha('#FFFFFF', 0.5),
        '--white__gray-mutted-5': withAlpha(card, 0.52),
        '--surface-midnight': darkBase,
        '--surface-midnight-overlay': withAlpha(darkBase, 0.72),
        '--surface-midnight-overlay-strong': withAlpha(darkBase, 0.78),
        '--surface-midnight-transparent': withAlpha(darkBase, 0),
        '--surface-night-overlay': withAlpha(darkBase, 0.55),
        '--surface-night-panel': withAlpha(darkBase, 0.78),
        '--surface-storage-dark': withAlpha(darkBase, 0.85),
        '--surface-storage-light': softSurface2,
        '--surface-storage-highlight': mix(accent, '#FFFFFF', 0.35),
        '--overlay-backdrop': withAlpha(darkBase, isDark ? 0.65 : 0.45),
        '--accent-cyan': accentCyan,
        '--accent-cyan-mutted-15': withAlpha(accentCyan, 0.15),
        '--accent-cyan-glow': withAlpha(accentCyan, 0.2),
        '--accent-blue-glow': withAlpha(control.fill, 0.4),
        '--accent-orange': accentOrange,
        '--accent-orange-glow': withAlpha(accentOrange, 0.4),
        '--status-success': successRaw,
        '--status-on-accent': statusOnAccent,
        '--status-success-bright': mix(successRaw, '#FFFFFF', 0.25),
        '--status-success-text': successText,
        '--status-success-soft': withAlpha(successRaw, 0.12),
        '--status-success-mutted-2': withAlpha(successRaw, 0.18),
        '--status-success-lime-soft': withAlpha(successRaw, 0.15),
        '--status-warning': warningRaw,
        '--status-warning-text': warningText,
        '--status-warning-soft': withAlpha(warningRaw, 0.14),
        '--status-warning-mutted': withAlpha(warningRaw, 0.18),
        '--status-danger': dangerRaw,
        '--status-danger-bright': mix(dangerRaw, '#FFFFFF', 0.22),
        '--status-danger-deep': mix(dangerRaw, '#000000', 0.15),
        '--status-danger-fill': dangerRaw,
        '--status-danger-token': dangerRaw,
        '--status-danger-text': dangerText,
        '--status-danger-text-soft': withAlpha(dangerRaw, 0.2),
        '--status-danger-mutted-45': withAlpha(dangerRaw, 0.45),
        '--status-danger-soft-09': withAlpha(dangerRaw, 0.09),
        '--status-danger-soft-12': withAlpha(dangerRaw, 0.12),
        '--status-danger-soft-15': withAlpha(dangerRaw, 0.15),
        '--status-danger-light-soft': withAlpha(dangerRaw, 0.15),
        '--status-danger-drag-soft': withAlpha(dangerRaw, 0.05),
        '--status-danger-file-soft': withAlpha(dangerRaw, 0.1),
        '--status-danger-file-faint': withAlpha(dangerRaw, 0.08),
        '--status-danger-file-outline': withAlpha(dangerRaw, 0.4),
        '--red': dangerRaw,
        '--red-bridge': dangerRaw,
        '--red-bridge-mutted-35': withAlpha(dangerRaw, 0.35),
        '--main-color-red': dangerRaw,
        '--green': successRaw,
        '--status-gradient-start': mix(accent, '#FF5F6D', 0.35),
        '--status-gradient-end': mix(accent, '#FFC371', 0.35),
        '--status-gradient-shadow': withAlpha(accent, 0.4),
        '--status-danger-glow': withAlpha(dangerRaw, 0.4),
        '--calendar-danger-glow': withAlpha(dangerRaw, 0.4),
        '--call-glow-blue': withAlpha(control.fill, 0.22),
        '--text-on-success': accessibleOnColor(successRaw),
        '--text-on-warning': accessibleOnColor(warningRaw),
        '--on-bright-accent': control.text,
        '--gray': text3,
        '--gray-light': mix(card, accentText, 0.7),
        '--grey-text': text2,
        '--text-color': text1,
        '--text-second-color': text2,
        '--text__gray': text2,
        '--transparent__gray': surface2,
        '--legacy-accent-soft-05': withAlpha(control.fill, 0.05),
        '--legacy-accent-08': withAlpha(control.fill, 0.08),
        '--legacy-accent-soft-2': softSurface2,
        '--legacy-blue-soft': softSurface,
        '--shadow-slate-soft': withAlpha(darkBase, 0.22),
        '--shadow-slate-medium': withAlpha(darkBase, 0.24),
        '--shadow-black-46': withAlpha(darkBase, 0.46),
        '--calendar-range-bg': withAlpha(accent, 0.18),
        '--calendar-range-bg-strong': withAlpha(accent, 0.34),
        '--calendar-range-border': accentText,
        '--chat-options-border': withAlpha(border, 0.8),
        '--chat-avatar-muted-bg': withAlpha('#FFFFFF', 0.24),
        '--chat-media-tile-bg': card,
        '--chat-media-overlay-soft': withAlpha(darkBase, 0.16),
        '--chat-media-play-bg': withAlpha(darkBase, 0.42),
        '--chat-media-upload-bg': withAlpha(darkBase, 0.44),
        '--chat-media-meta-bg': withAlpha(darkBase, 0.48),
        '--chat-drop-overlay-bg': withAlpha(control.fill, 0.45),
        '--code-surface': codeSurface,
        '--code-text': codeText,
        '--code-text-muted': codeMuted,
        '--code-accent': codeAccent,
        '--file-preview-code-bg': codeSurface,
        '--file-preview-code-frame-bg': mix(codeSurface, '#FFFFFF', 0.06),
        '--file-preview-code-line-number': withAlpha(codeMuted, 0.75),
        '--file-preview-document-bg': card,
        '--file-preview-document-text': text1,
        '--file-preview-document-muted': text3,
        '--file-preview-document-border': border,
        '--file-preview-document-header-bg': surface2,
        '--file-preview-document-header-text': text2,
        '--file-preview-paper-bg': card,
        '--file-preview-paper-shadow': withAlpha(darkBase, 0.16),
        '--file-preview-paper-shadow-soft': withAlpha(darkBase, 0.14),
        '--file-preview-warning-bg': withAlpha(warningRaw, 0.12),
        '--file-preview-warning-border': withAlpha(warningRaw, 0.3),
        '--file-preview-warning-text': warningText,
        '--file-preview-badge-bg': softSurface2,
        '--file-preview-badge-text': accentText,
        '--syntax-comment': codeMuted,
        '--syntax-string': ensureTextContrast(successRaw, codeSurface, 4.5),
        '--syntax-number': ensureTextContrast(warningRaw, codeSurface, 4.5),
        '--syntax-keyword': codeAccent,
        '--syntax-attr': ensureTextContrast(mix(accent, '#F0ABFC', 0.5), codeSurface, 4.5),
        '--surface-neutral-disabled': mix(surface2, bg, 0.45)
    }

    return {
        control,
        tokens: {
            ...mutedTokens,
            ...extendedTokens,
            '--theme-color-scheme': isDark ? 'dark' : 'light',
            '--theme-wave-color': waveColor || control.fill,
            '--surface-page': bg,
            '--surface-primary': card,
            '--surface-raised': elevated,
            '--surface-control': surface2,
            '--surface-subtle': softSurface,
            '--surface-hover': surfaceHover,
            '--surface-selected': softSurface2,
            '--surface-neutral-disabled': surface2,
            '--border-color-card': border,
            '--border-color-input': borderStrong,
            '--border-control': borderStrong,
            '--divider-color': border,
            '--border__line': border,
            '--color-border': border,
            '--text-primary': text1,
            '--text-secondary': text2,
            '--text-muted': text3,
            '--interactive-color': accentText,
            '--accent-color': control.fill,
            '--main-color': control.fill,
            '--main-color-site': control.fill,
            '--main-color-site-10': withAlpha(control.fill, 0.1),
            '--main-color-site-20': withAlpha(control.fill, 0.2),
            '--blue__white': accentText,
            '--white__gray': card,
            '--focus-ring-color': focusBorder,
            '--text-on-interactive': control.text,
            '--text-on-accent': control.text,
            '--autofill-surface': surface2,
            '--shadow-soft': withAlpha(control.fill, isDark ? 0.24 : 0.12),
            '--shadow-medium': withAlpha(control.fill, isDark ? 0.32 : 0.2),
            '--shadow-strong': withAlpha(control.fill, isDark ? 0.42 : 0.34),
            '--chat-media-tile-bg': card,
            '--accent-hover': control.hover,
            '--accent-pressed': control.pressed,
            '--link': accentText,
            '--link-hover': linkHover
        }
    }
}

const appliedThemeKeys = new WeakMap()

export function applyPaletteToRoot(root, config) {
    const resolved = resolveThemePalette(config.themeId, config)
    const previousKeys = appliedThemeKeys.get(root) || new Set()
    if (resolved.colorMode === 'default') {
        for (const key of new Set([...previousKeys, ...DYNAMIC_THEME_VARS])) {
            root.style.removeProperty(key)
        }
        appliedThemeKeys.delete(root)
        delete root.dataset.colorMode
        return resolved
    }
    const { tokens } = buildPaletteTokens(resolved)
    for (const key of previousKeys) {
        if (!(key in tokens)) root.style.removeProperty(key)
    }
    root.dataset.colorMode = 'custom'
    for (const [key, value] of Object.entries(tokens)) {
        root.style.setProperty(key, value)
    }
    appliedThemeKeys.set(root, new Set(Object.keys(tokens)))
    return resolved
}
