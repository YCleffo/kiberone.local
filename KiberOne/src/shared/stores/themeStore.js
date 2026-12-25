import { defineStore } from 'pinia'
import { ref } from 'vue'
import { applyPaletteToRoot, THEME_OPTIONS } from '@/shared/theme/palette.js'

export const AVAILABLE_THEMES = Object.freeze(THEME_OPTIONS.map((theme) => theme.value))

const normalizeTheme = (theme) => {
    if (!AVAILABLE_THEMES.includes(theme)) return 'light'
    return theme
}

let themeChangedListener = null

export const setThemeChangedListener = (listener) => {
    themeChangedListener = typeof listener === 'function' ? listener : null
}

const notifyThemeChanged = () => {
    if (typeof themeChangedListener !== 'function') return
    try {
        themeChangedListener()
    } catch {
        // Persisting theme settings must never break theme switching.
    }
}

function updateThemeColor() {
    const root = document.documentElement
    const color = getComputedStyle(root).getPropertyValue('--surface-page').trim()
    if (color) {
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', color)
    }
}

export const useThemeStore = defineStore('theme', () => {
    const currentTheme = ref('light')
    const displayedTheme = ref('light')
    let systemThemeListener = null

    const renderTheme = (theme) => {
        const root = document.documentElement
        root.classList.add('theme-switching-instant')

        displayedTheme.value = theme
        root.setAttribute('data-theme', theme)
        applyPaletteToRoot(root, { themeId: theme })
        updateThemeColor()

        void root.offsetWidth
        root.classList.remove('theme-switching-instant')
    }

    const applyThemeToDocument = (theme) => {
        currentTheme.value = theme
        renderTheme(theme)
    }

    const previewTheme = (theme) => {
        if (AVAILABLE_THEMES.includes(theme) && displayedTheme.value !== theme) renderTheme(theme)
    }

    const clearThemePreview = () => {
        if (displayedTheme.value !== currentTheme.value) renderTheme(currentTheme.value)
    }

    const detectSystemTheme = () => {
        const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches
        applyThemeToDocument(prefersDark ? 'dark' : 'light')
    }

    const toggleTheme = () => {
        const currentIndex = AVAILABLE_THEMES.indexOf(currentTheme.value)
        const nextIndex = currentIndex === -1 ? 0 : (currentIndex + 1) % AVAILABLE_THEMES.length
        setTheme(AVAILABLE_THEMES[nextIndex])

        notifyThemeChanged()
    }

    const setTheme = (theme) => {
        const normalizedTheme = normalizeTheme(theme)
        applyThemeToDocument(normalizedTheme)
        localStorage.setItem('theme', normalizedTheme)
    }

    const applyTheme = () => {
        const savedTheme = localStorage.getItem('theme')

        if (savedTheme) {
            const theme = normalizeTheme(savedTheme)
            applyThemeToDocument(theme)
            if (theme !== savedTheme) localStorage.setItem('theme', theme)
        } else {
            detectSystemTheme()
        }

        watchSystemThemeChanges()
    }

    const resetTheme = ({ sync = true } = {}) => {
        localStorage.removeItem('theme')
        detectSystemTheme()
        if (sync) notifyThemeChanged()
    }

    const updateSystemTheme = (event) => {
        if (!localStorage.getItem('theme')) {
            applyThemeToDocument(event.matches ? 'dark' : 'light')
        }
    }

    const watchSystemThemeChanges = () => {
        if (systemThemeListener) {
            systemThemeListener.removeEventListener('change', updateSystemTheme)
        }

        const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)')
        systemThemeListener = mediaQuery
        mediaQuery.addEventListener('change', updateSystemTheme)
    }

    return {
        currentTheme,
        displayedTheme,
        previewTheme,
        clearThemePreview,
        detectSystemTheme,
        toggleTheme,
        applyTheme,
        resetTheme,
        setTheme,
        watchSystemThemeChanges
    }
})
