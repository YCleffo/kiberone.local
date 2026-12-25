import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useThemeStore, AVAILABLE_THEMES } from '@/shared/stores/themeStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { configureUiPreferencesPersistence, useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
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
        configureUiPreferencesPersistence((settings, options) => useUserStore().saveSettings(settings, options))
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
        configureUiPreferencesPersistence(null)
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

        it('cycles through all themes when toggling, including palette presets', () => {
            const store = useThemeStore()
            store.setTheme('light')

            for (const expected of [
                'dark',
                'darkPurple',
                'mt9009',
                'hanok',
                'lilDragon',
                'rosePineDawn',
                'blueberry',
                'vaporwave',
                'matchaMoccha',
                'bento',
                'nord',
                'mt8008',
                'dracula',
                'serika',
                'stride',
                'lavenderLemon',
                'blueHoney',
                'aquaSplash',
                'aquaCoral',
                'aquaLilac',
                'light'
            ]) {
                store.toggleTheme()
                expect(store.currentTheme).toBe(expected)
                expect(document.documentElement.getAttribute('data-theme')).toBe(expected)
            }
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
            expect(AVAILABLE_THEMES).toEqual([
                'light',
                'dark',
                'darkPurple',
                'mt9009',
                'hanok',
                'lilDragon',
                'rosePineDawn',
                'blueberry',
                'vaporwave',
                'matchaMoccha',
                'bento',
                'nord',
                'mt8008',
                'dracula',
                'serika',
                'stride',
                'lavenderLemon',
                'blueHoney',
                'aquaSplash',
                'aquaCoral',
                'aquaLilac'
            ])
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

            api.get.mockResolvedValue({
                data: { data: { account: { actor_type: 'staff', id: 7, role: 'Суперадмин', settings: { theme: 'light' } } } }
            })
            await userStore.refreshCurrentUser()
            expect(themeStore.currentTheme).toBe('dark')

            resolveRequest({ data: { success: true } })
            await savePromise
        })

        it('restores account appearance over stale browser values before rendering', async () => {
            localStorage.setItem('uiRadius', '4')
            localStorage.setItem('uiScale', '75')
            localStorage.setItem('transitionSpeed', JSON.stringify('slow'))
            const preferences = useUiPreferencesStore()
            preferences.loadStateFromLocalStorage()
            const auth = useAuthStore()
            auth.setSession({ token: 'test-token' })
            api.get.mockResolvedValue({
                data: {
                    success: true,
                    data: { account: {
                        id: 7,
                        actor_type: 'staff',
                        role: 'admin',
                        settings: { theme: 'hanok', uiRadius: 24, uiScale: 110, transitionSpeed: 'fast', itemsPerPage: 25 }
                    } }
                }
            })

            await expect(auth.validateStoredSession()).resolves.toBe(true)
            expect(preferences.uiRadius).toBe(24)
            expect(preferences.uiScale).toBe(110)
            expect(preferences.itemsPerPage).toBe(25)
            expect(document.documentElement.style.getPropertyValue('--ui-radius')).toBe('24px')
            expect(document.documentElement.style.getPropertyValue('--ui-scale')).toBe('1.1')
            expect(document.documentElement.style.getPropertyValue('--app-transition-speed')).toBe('0.15s')
            expect(localStorage.getItem('uiRadius')).toBe('24')
            expect(useThemeStore().currentTheme).toBe('hanok')

            const persist = vi.fn()
            configureUiPreferencesPersistence(persist)
            preferences.setUiRadius(16)
            useUserStore().syncFromAuthSession()
            expect(preferences.uiRadius).toBe(16)
        })

        it('loads the settings of the new account without retaining missing settings from the previous one', () => {
            const auth = useAuthStore()
            const preferences = useUiPreferencesStore()
            auth.setSession({ account: { id: 1, actor_type: 'staff', settings: { uiRadius: 24, uiScale: 125, theme: 'hanok' } }, validated: true })
            auth.setSession({ account: { id: 2, actor_type: 'parent', settings: { uiRadius: 6 } }, validated: true })
            expect(preferences.uiRadius).toBe(6)
            expect(preferences.uiScale).toBe(100)
            expect(useThemeStore().currentTheme).toBe('light')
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
            expect(tokensCss).toContain('--white__gray: #162033;')
            expect(tokensCss).toContain('--main-color: #101a2e;')
            expect(tokensCss).toContain('--blue__white: #a8c3ff;')
            expect(tokensCss).toContain('--red: #ef4444;')
            expect(tokensCss).toContain('--border-color-card: rgba(255, 255, 255, 0.14);')

            // Verify black-mutted-5 is not dark 24, 24, 24 in dark theme
            const darkSection = tokensCss.slice(tokensCss.indexOf(":root[data-theme='dark']"))
            const darkBlock = darkSection.slice(0, darkSection.indexOf('}'))
            expect(darkBlock).not.toContain('--black-mutted-5: rgba(24, 24, 24, 0.5);')
            expect(darkBlock).toContain('--black-mutted-5: rgba(255, 255, 255, 0.5);')
        })

        it('defines semantic text and surface tokens for every theme', () => {
            expect(tokensCss).toContain('--surface-primary: var(--white__gray);')
            expect(tokensCss).toContain('--text-primary: #f3f6ff;')
            expect(tokensCss).toContain('--text-secondary: #c0cce2;')
            expect(tokensCss).toContain('--autofill-surface: #1e2c47;')
            expect(tokensCss).toContain('--text-on-accent: var(--white);')
            expect(tokensCss).toContain('--status-danger-text: #fca5a5;')
        })

        it.each(['light', 'darkPurple', 'dark'])('defines each %s token exactly once', (theme) => {
            const blocks = [...tokensCss.matchAll(new RegExp(
                `:root\\[data-theme='${theme}'\\]\\s*\\{([^}]+)\\}`, 'g'
            ))]
            expect(blocks).toHaveLength(1)
            const names = [...blocks[0][1].matchAll(/(--[\w-]+):/g)].map((match) => match[1])
            expect(new Set(names).size).toBe(names.length)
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

    describe('Decorative corner shapes removal', () => {
        const layoutCssPath = path.resolve(__dirname, '../../shared/styles/layout.css')
        const layoutCss = fs.readFileSync(layoutCssPath, 'utf-8')

        const calendarPath = path.resolve(__dirname, '../../shared/ui/date-picker/BigCalendar.vue')
        const calendarContent = fs.readFileSync(calendarPath, 'utf-8')

        const spritePath = path.resolve(__dirname, '../../shared/ui/system/AppIconSprite.vue')
        const spriteContent = fs.readFileSync(spritePath, 'utf-8')

        it('nav corner svg component and styles are removed', () => {
            const navRoundetPath = path.resolve(__dirname, '../../shared/ui/system/NavRoundet.vue')

            expect(fs.existsSync(navRoundetPath)).toBe(false)
            expect(layoutCss).not.toContain('nav__roundet')
        })

        it('calendar corner svg decorations and icon symbols are removed', () => {
            expect(calendarContent).not.toContain('cornered__calendar__task')
            expect(calendarContent).not.toContain('corner-pc-')
            expect(calendarContent).not.toContain('corner-mobile-')
            expect(spriteContent).not.toContain('icon-corner-')
        })
    })
})
