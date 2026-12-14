import { updateThemeColor, useThemeStore } from '@/app/stores/themeStore.js'

export function useThemeManager() {
    const themeStore = useThemeStore()

    return {
        currentTheme: themeStore.currentTheme,
        toggleTheme: themeStore.toggleTheme,
        resetTheme: themeStore.resetTheme,
        applyTheme: themeStore.applyTheme,
        updateThemeColor
    }
}
