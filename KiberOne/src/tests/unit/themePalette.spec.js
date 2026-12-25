import { describe, expect, it, beforeEach } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import {
    applyPaletteToRoot,
    buildPaletteTokens,
    contrastRatio,
    PALETTE_PRESETS,
    THEME_OPTIONS,
    resolveThemePalette
} from '@/shared/theme/palette.js'
import { useThemeStore } from '@/shared/stores/themeStore.js'

describe('dynamic theme palettes', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        document.documentElement.removeAttribute('style')
        document.documentElement.removeAttribute('data-color-mode')
    })

    it('includes 9009 and Hanok presets from Platform', () => {
        expect(PALETTE_PRESETS.find((preset) => preset.id === 'mt_9009')).toMatchObject({
            label: '9009',
            accent: '#7FA480',
            background: '#EEEBE2'
        })
        expect(PALETTE_PRESETS.find((preset) => preset.id === 'mt_hanok')).toMatchObject({
            label: 'Ханок',
            accent: '#513A2A',
            background: '#D8D2C3'
        })
    })

    it('builds contrast-aware legacy tokens for 9009 and Hanok', () => {
        for (const themeId of ['mt9009', 'hanok']) {
            const palette = resolveThemePalette(themeId)
            const { tokens } = buildPaletteTokens(palette)
            expect(tokens['--surface-page']).toMatch(/^#[0-9A-F]{6}$/u)
            expect(
                contrastRatio(tokens['--text-primary'], tokens['--surface-primary'])
            ).toBeGreaterThanOrEqual(4.5)
            expect(
                contrastRatio(tokens['--interactive-color'], tokens['--surface-primary'])
            ).toBeGreaterThanOrEqual(4.5)
            expect(
                contrastRatio(tokens['--text-on-accent'], tokens['--accent-color'])
            ).toBeGreaterThanOrEqual(4.5)
        }
    })

    it('resolves contrast-aware tokens for every custom theme option', () => {
        const customThemes = THEME_OPTIONS.filter(
            (option) => !['light', 'dark', 'darkPurple'].includes(option.value)
        )
        expect(customThemes.length).toBeGreaterThanOrEqual(12)
        for (const { value } of customThemes) {
            const palette = resolveThemePalette(value)
            expect(palette.colorMode).toBe('custom')
            const { tokens } = buildPaletteTokens(palette)
            expect(tokens['--surface-page']).toMatch(/^#[0-9A-F]{6}$/u)
            expect(
                contrastRatio(tokens['--text-primary'], tokens['--surface-primary'])
            ).toBeGreaterThanOrEqual(4.5)
            expect(
                contrastRatio(tokens['--text-on-accent'], tokens['--accent-color'])
            ).toBeGreaterThanOrEqual(4.5)
        }
    })

    it('preserves the requested accent, background and secondary colors of the new palettes', () => {
        for (const [theme, accent, background, secondary] of [
            ['stride', '#5F7377', '#F6F6F6', null],
            ['lavenderLemon', '#A8A3F4', '#EDEFEF', '#F9EE9D'],
            ['blueHoney', '#F1C342', '#FAF5EE', '#A2C2D0'],
            ['aquaSplash', '#77DDE7', '#F8F4E8', '#FFBD82'],
            ['aquaCoral', '#FF8882', '#FFF1EA', '#77DDE7'],
            ['aquaLilac', '#C8A2CA', '#F5F0F6', '#77DDE7']
        ]) {
            const { tokens } = buildPaletteTokens(resolveThemePalette(theme))
            expect(tokens['--accent-color']).toBe(accent)
            expect(tokens['--surface-page']).toBe(background)
            if (secondary) expect(tokens['--surface-selected']).toBe(secondary)
            expect(contrastRatio(tokens['--text-primary'], tokens['--surface-selected'])).toBeGreaterThanOrEqual(4.5)
        }
        expect(buildPaletteTokens(resolveThemePalette('blueHoney')).tokens['--theme-wave-color']).toBe('#A2C2D0')
        for (const theme of ['aquaSplash', 'aquaCoral', 'aquaLilac']) {
            expect(buildPaletteTokens(resolveThemePalette(theme)).tokens['--theme-wave-color']).toBe('#77DDE7')
        }
    })

    it('previews a theme without modifying the saved theme and restores it on exit', () => {
        const store = useThemeStore()
        store.setTheme('hanok')
        store.previewTheme('blueHoney')
        expect(store.currentTheme).toBe('hanok')
        expect(store.displayedTheme).toBe('blueHoney')
        expect(localStorage.getItem('theme')).toBe('hanok')
        expect(document.documentElement.dataset.theme).toBe('blueHoney')
        store.clearThemePreview()
        expect(document.documentElement.dataset.theme).toBe('hanok')
        expect(store.displayedTheme).toBe('hanok')
    })

    it('applies palette CSS variables to root and clears them for default themes', () => {
        const store = useThemeStore()
        store.setTheme('mt9009')
        const root = document.documentElement
        expect(root.getAttribute('data-theme')).toBe('mt9009')
        expect(root.dataset.colorMode).toBe('custom')
        expect(root.style.getPropertyValue('--surface-page')).toBeTruthy()
        expect(root.style.getPropertyValue('--main-color')).toBeTruthy()

        store.setTheme('hanok')
        expect(root.getAttribute('data-theme')).toBe('hanok')
        expect(root.style.getPropertyValue('--surface-page')).toBeTruthy()

        store.setTheme('light')
        expect(root.dataset.colorMode).toBeUndefined()
        expect(root.style.getPropertyValue('--surface-page')).toBe('')
        expect(root.style.getPropertyValue('--main-color')).toBe('')
    })

    it('supports arbitrary custom palette seeds', () => {
        const root = document.createElement('div')
        applyPaletteToRoot(root, {
            themeId: 'custom',
            colorMode: 'custom',
            accentColor: '#E11D48',
            backgroundColor: '#101820',
            resolvedTheme: 'dark'
        })
        expect(root.style.getPropertyValue('--main-color')).toBeTruthy()
        expect(root.dataset.colorMode).toBe('custom')
    })
})
