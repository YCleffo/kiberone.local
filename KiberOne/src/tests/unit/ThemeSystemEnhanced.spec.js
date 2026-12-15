import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useThemeStore, AVAILABLE_THEMES } from '@/app/stores/themeStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import api from '@/shared/lib/http/axios.js'
import fs from 'node:fs'
import path from 'node:path'

vi.mock('@/shared/lib/http/axios.js', async () => {
    const { createAxiosMock } = await vi.importActual('@/tests/helpers')
    return { default: createAxiosMock() }
})

describe('Theme System Enhanced & Corner Modernization Tests', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        localStorage.clear()
        document.documentElement.removeAttribute('data-theme')
        vi.stubGlobal(
            'matchMedia',
            vi.fn(() => ({
                matches: false,
                addEventListener: vi.fn(),
                removeEventListener: vi.fn()
            }))
        )
    })

    afterEach(() => {
        localStorage.clear()
        document.documentElement.removeAttribute('data-theme')
        vi.restoreAllMocks()
        vi.unstubAllGlobals()
    })

    describe('themeStore with Dark Theme Enabled', () => {
        it('allows setting dark theme and updates data-theme attribute', () => {
            const store = useThemeStore()
            store.setTheme('dark')

            expect(store.currentTheme).toBe('dark')
            expect(document.documentElement.getAttribute('data-theme')).toBe('dark')
            expect(localStorage.getItem('theme')).toBe('dark')
        })

        it('cycles through all three themes when toggling: light -> dark -> darkPurple', () => {
            const store = useThemeStore()
            store.setTheme('light')

            store.toggleTheme()
            expect(store.currentTheme).toBe('dark')
            expect(document.documentElement.getAttribute('data-theme')).toBe('dark')

            store.toggleTheme()
            expect(store.currentTheme).toBe('darkPurple')
            expect(document.documentElement.getAttribute('data-theme')).toBe('darkPurple')

            store.toggleTheme()
            expect(store.currentTheme).toBe('light')
            expect(document.documentElement.getAttribute('data-theme')).toBe('light')
        })

        it('preserves light and darkPurple themes without modification', () => {
            const store = useThemeStore()
            store.setTheme('darkPurple')
            expect(store.currentTheme).toBe('darkPurple')
            expect(document.documentElement.getAttribute('data-theme')).toBe('darkPurple')

            store.setTheme('light')
            expect(store.currentTheme).toBe('light')
            expect(document.documentElement.getAttribute('data-theme')).toBe('light')
        })

        it('replaces an unknown persisted theme with the safe light theme', () => {
            localStorage.setItem('theme', 'broken-theme')
            const store = useThemeStore()

            store.applyTheme()

            expect(store.currentTheme).toBe('light')
            expect(document.documentElement.getAttribute('data-theme')).toBe('light')
            expect(localStorage.getItem('theme')).toBe('light')
            expect(AVAILABLE_THEMES).toEqual(['light', 'dark', 'darkPurple'])
        })

        it('does not restore a stale theme while the new setting is still saving', async () => {
            const authStore = useAuthStore()
            authStore.setSession({
                account: {
                    actor_type: 'staff',
                    id: 7,
                    role: 'Суперадмин',
                    settings: JSON.stringify({ theme: 'light' })
                },
                validated: true
            })

            const userStore = useUserStore()
            userStore.syncFromAuthSession()

            let resolveRequest
            api.post.mockReturnValue(
                new Promise((resolve) => {
                    resolveRequest = resolve
                })
            )

            const themeStore = useThemeStore()
            const modalStore = useModalStore()
            themeStore.setTheme('dark')
            const savePromise = modalStore.syncWithDatabase()

            userStore.syncFromAuthSession()
            expect(themeStore.currentTheme).toBe('dark')
            expect(JSON.parse(authStore.account.settings).theme).toBe('dark')

            resolveRequest({ data: { success: true } })
            await savePromise
        })
    })

    describe('CSS Tokens & Dark Theme Variables Integrity', () => {
        const tokensCssPath = path.resolve(__dirname, '../../shared/styles/tokens.css')
        const tokensCss = fs.readFileSync(tokensCssPath, 'utf-8')

        it('preserves light theme blue main-color and darkPurple burgundy color', () => {
            expect(tokensCss).toContain(":root[data-theme='light']")
            expect(tokensCss).toContain('--main-color: rgb(34, 96, 255);')

            expect(tokensCss).toContain(":root[data-theme='darkPurple']")
            expect(tokensCss).toContain('--main-color: rgb(156, 31, 73);')
        })

        it('defines proper dark theme tokens with fixed black-mutted-5 and red accent', () => {
            expect(tokensCss).toContain(":root[data-theme='dark']")
            expect(tokensCss).toContain('--white__gray: #222a3b;')
            expect(tokensCss).toContain('--main-color: rgb(27, 37, 63);')
            expect(tokensCss).toContain('--blue__white: rgb(240, 240, 240);')
            expect(tokensCss).toContain('--red: #ef4444;')
            expect(tokensCss).toContain('--border-color-card: rgba(255, 255, 255, 0.12);')

            // Verify black-mutted-5 is not dark 24, 24, 24 in dark theme
            const darkSection = tokensCss.slice(tokensCss.indexOf(":root[data-theme='dark']"))
            const darkBlock = darkSection.slice(0, darkSection.indexOf('}'))
            expect(darkBlock).not.toContain('--black-mutted-5: rgba(24, 24, 24, 0.5);')
            expect(darkBlock).toContain('--black-mutted-5: rgba(255, 255, 255, 0.5);')
        })

        it('defines semantic text and surface tokens for every theme', () => {
            expect(tokensCss).toContain('--surface-primary: var(--white__gray);')
            expect(tokensCss).toContain('--text-primary: #f2f5ff;')
            expect(tokensCss).toContain('--text-secondary: #b8c5db;')
            expect(tokensCss).toContain('--autofill-surface: #293b5c;')
            expect(tokensCss).toContain('--text-on-accent: var(--white);')
            expect(tokensCss).toContain('--status-danger-text: #fca5a5;')
        })

        it('keeps the dark interactive foreground and primary action readable', () => {
            const darkTheme = tokensCss.split(":root[data-theme='dark'] {").pop().split('}')[0]
            const token = (name) => darkTheme.match(new RegExp(`--${name}: #([a-f0-9]{6});`))[1]
            const luminance = (hex) => {
                const channels = hex.match(/../g).map((channel) => parseInt(channel, 16) / 255)
                const [r, g, b] = channels.map((channel) =>
                    channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4
                )
                return 0.2126 * r + 0.7152 * g + 0.0722 * b
            }
            const contrast = (first, second) => {
                const values = [luminance(token(first)), luminance(token(second))].sort(
                    (a, b) => b - a
                )
                return (values[0] + 0.05) / (values[1] + 0.05)
            }

            expect(contrast('interactive-color', 'surface-raised')).toBeGreaterThanOrEqual(4.5)
            expect(contrast('text-on-interactive', 'accent-color')).toBeGreaterThanOrEqual(4.5)
            expect(contrast('text-primary', 'autofill-surface')).toBeGreaterThanOrEqual(4.5)
            expect(contrast('border-control', 'surface-control')).toBeGreaterThanOrEqual(3)
        })
    })

    describe('Corner Styles Modernization (layout.css & BigCalendar.vue)', () => {
        const layoutCssPath = path.resolve(__dirname, '../../shared/styles/layout.css')
        const layoutCss = fs.readFileSync(layoutCssPath, 'utf-8')

        const calendarPath = path.resolve(__dirname, '../../shared/ui/date-picker/BigCalendar.vue')
        const calendarContent = fs.readFileSync(calendarPath, 'utf-8')

        it('nav corners in layout.css use mask-image and background-color for smooth coloring', () => {
            expect(layoutCss).toContain('mask-image: var(--nav-roundet-left-box);')
            expect(layoutCss).toContain('mask-image: var(--nav-roundet-right-box);')
            expect(layoutCss).toContain('background-color: var(--surface-primary);')
            expect(layoutCss).toContain(
                'transition: background-color var(--app-transition-speed) var(--motion-ease-standard);'
            )
        })

        it('nav roundet tokens are inlined as data URIs with zero external SVG file requests', () => {
            const tokensCssPath = path.resolve(__dirname, '../../shared/styles/tokens.css')
            const tokensCss = fs.readFileSync(tokensCssPath, 'utf-8')
            expect(tokensCss).toContain('--nav-roundet-left-box: url("data:image/svg+xml')
            expect(tokensCss).toContain('--nav-roundet-right-box: url("data:image/svg+xml')
            expect(tokensCss).not.toContain("url('../../assets/img/nav-roundet")
        })

        it('calendar corners in BigCalendar.vue support currentColor and smooth transition', () => {
            expect(calendarContent).toContain('color: var(--white__gray);')
            expect(calendarContent).toContain(
                'transition: color var(--app-transition-speed) var(--motion-ease-standard);'
            )
            expect(calendarContent).toContain('fill: currentColor;')
            expect(calendarContent).not.toContain(
                '.cornered__calendar__task__pc__up path {\n    transition: none;\n}'
            )
        })
    })
})
