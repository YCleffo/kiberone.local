import { defineStore } from 'pinia'

let popstateListener = null
import { markRaw } from 'vue'
import { setThemeChangedListener, useThemeStore } from '@/app/stores/themeStore.js'
import { DEFAULT_ACCENT } from '@/app/theme/palette.js'
import {
    getAppAudioContext,
    migrateNotificationSoundDefaults,
    syncSystemSoundsEnabled
} from '@/features/settings/lib/systemAudio.js'
import { syncHapticsEnabled, syncHapticAudioEnabled } from '@/shared/lib/directives/vVibrate.js'
import { useUserStore } from '@/features/student/stores/userStore.js'

const UI_SHAPE_BASE_PX = 12
const UI_SHAPE_MIN_PX = 0
const UI_SHAPE_MAX_PX = 24
const UI_SCALE_MIN = 75
const UI_SCALE_MAX = 125
const UI_SCALE_DEFAULT = 100
const LEGACY_UI_SHAPE_SCALE_KEY = 'uiShapeScale'

const normalizeUiShapePx = (value, fallback = UI_SHAPE_BASE_PX) => {
    const numeric = Number(value)
    if (!Number.isFinite(numeric)) return fallback
    return Math.min(UI_SHAPE_MAX_PX, Math.max(UI_SHAPE_MIN_PX, Math.round(numeric)))
}

const migrateLegacyUiShapeScale = (scale) => {
    const numeric = Number(scale)
    if (!Number.isFinite(numeric)) return null
    const clamped = Math.min(200, Math.max(0, numeric))
    return normalizeUiShapePx((UI_SHAPE_BASE_PX * clamped) / 100)
}

const normalizeUiScale = (value, fallback = UI_SCALE_DEFAULT) => {
    const numeric = Number(value)
    if (!Number.isFinite(numeric)) return fallback
    return Math.min(UI_SCALE_MAX, Math.max(UI_SCALE_MIN, Math.round(numeric)))
}

const parseStoredSetting = (raw) => {
    try {
        return JSON.parse(raw)
    } catch {
        return raw
    }
}

const safeLocalStorageSet = (key, value) => {
    try {
        localStorage.setItem(key, value)
        return true
    } catch {
        return false
    }
}

const safeLocalStorageGet = (key) => {
    try {
        return localStorage.getItem(key)
    } catch {
        return null
    }
}

const LOCAL_SETTING_KEYS = [
    'isHeadersControls',
    'isHeadersControlsMobile',
    'timeColumn',
    'symbolColumn',
    'speedColumn',
    'accuracyColumn',
    'wordColumn',
    'trainerColumn',
    'isDatepickerToggle',
    'calendarViewMode',
    'isBackVideo',
    'isCustomCursorEnabled',
    'transitionSpeed',
    'isNotificationSoundEnabled',
    'isHapticsEnabled',
    'isHapticAudioEnabled',
    'notificationDuration',
    'bgType',
    'bgAudioReactive',
    'bgSensitivity',
    'bgVisRadius',
    'bgVisBarLength',
    'bgVisBarWidth',
    'bgVisAudioCount',
    'bgVisColorType',
    'bgVisCustomColor',
    'bgVisAutoRotate',
    'bgVisRotateSpeed',
    'bgVisBassShake',
    'bgVisBassIntensity',
    'bgVisParticles',
    'bgVisParticleCount',
    'bgVisParticleStyle',
    'bgVisShowClock',
    'bgVisShowText',
    'bgVisTextString',
    'bgWaveSpeed',
    'bgWaveInnerLines',
    'bgWaveOuterLines',
    'bgWaveWarp',
    'bgWaveRotation',
    'bgWaveEdgeFade',
    'bgWaveColorCycle',
    'bgWaveColorType',
    'bgWaveCustomColor',
    'bgWaveBrightness',
    'bgRefractionEnabled',
    'bgRefractionRadius',
    'bgRefractionStrength',
    'bgRefractionFalloff',
    'bgRefractionSmooth',
    'itemsPerPage',
    'uiRadius',
    'uiScale'
]

const DATABASE_SETTING_KEYS = LOCAL_SETTING_KEYS.filter((key) => key !== 'isHeadersControlsMobile')

const HISTORY_SETTING_KEYS = [
    'isMenuOpenRight',
    'isMenuOpenLeft',
    'isMobileHeadMenuOpen',
    'isFilterOpen',
    'isDatepickerOpen'
]

export const useModalStore = defineStore('modalStore', {
    state: () => ({
        isModalVisible: false,
        modalTitle: '',
        modalContent: null,
        isPreviewVisible: false,
        previewNode: null,
        previewUrl: '',

        isMobileHeadMenuOpen: false,

        isMenuOpenRight: false,
        isMenuOpenLeft: false,

        isFilterOpen: false,

        isDatepickerOpen: false,
        isDatepickerToggle: true,
        iscloseDatepicker: false,
        calendarViewMode: 'calendar',

        isBackVideo: true,
        isRemovingClass: false,
        isHeadersControls: null,
        isHeadersControlsMobile: null,

        isFullScreen: false,
        isCustomCursorEnabled: true,

        timeColumn: true,
        symbolColumn: true,
        speedColumn: true,
        accuracyColumn: true,
        wordColumn: true,
        trainerColumn: true,

        transitionSpeed: 'normal',
        uiRadius: UI_SHAPE_BASE_PX,
        uiScale: UI_SCALE_DEFAULT,

        params: {},
        onBeforeCloseStack: [],

        // Settings mobile overlays
        activeCategoryPage: null,
        activeMobileSubPage: null,

        // History management
        historyStackCount: 0,
        focusedElementBeforeModal: null,
        isProgrammaticPop: false,
        isClosingFromPop: false,
        isHistoryInitialized: false,

        // Notification & Haptic Settings
        isNotificationSoundEnabled: false,
        isHapticsEnabled: true,
        isHapticAudioEnabled: false,
        notificationDuration: 2500,

        // Background & Visualizer Settings
        bgType: 'combined', // 'shader' | 'visualizer' | 'combined'
        bgAudioReactive: false,
        bgSensitivity: 1.2,
        bgVisRadius: 80,
        bgVisBarLength: 100,
        bgVisBarWidth: 3,
        bgVisAudioCount: 128,
        bgVisColorType: 'rainbow', // 'rainbow' | 'theme' | 'custom'
        bgVisCustomColor: DEFAULT_ACCENT,
        bgVisAutoRotate: true,
        bgVisRotateSpeed: 0.5,
        bgVisBassShake: true,
        bgVisBassIntensity: 10,
        bgVisParticles: true,
        bgVisParticleCount: 150,
        bgVisParticleStyle: 1, // 1 | 2
        bgVisShowClock: true,
        bgVisShowText: false,
        bgVisTextString: 'KiberOne',
        bgWaveSpeed: 0.22,
        bgWaveInnerLines: 41,
        bgWaveOuterLines: 16,
        bgWaveWarp: 0.26,
        bgWaveRotation: -37,
        bgWaveEdgeFade: 0,
        bgWaveColorCycle: '#ffffff',
        bgWaveColorType: 'theme',
        bgWaveCustomColor: DEFAULT_ACCENT,
        bgWaveBrightness: 1.0,
        bgRefractionEnabled: true,
        bgRefractionRadius: 165,
        bgRefractionStrength: 0.2,
        bgRefractionFalloff: 1.5,
        bgRefractionSmooth: 0.03,
        itemsPerPage: 100
    }),

    getters: {
        resolvedHeadersControls: (state) => {
            const isMobileDevice = typeof window !== 'undefined' && window.innerWidth <= 1040
            if (isMobileDevice) {
                return state.isHeadersControlsMobile !== null
                    ? state.isHeadersControlsMobile
                    : false
            } else {
                return state.isHeadersControls !== null ? state.isHeadersControls : false
            }
        },
        isAnyMenuOpen: (state) => {
            return !!(state.isMenuOpenRight || state.isMenuOpenLeft || state.isMobileHeadMenuOpen)
        }
    },

    actions: {
        toggleHeadersSetting() {
            const isMobileDevice = typeof window !== 'undefined' && window.innerWidth <= 1040
            const currentResolved = this.resolvedHeadersControls
            const key = isMobileDevice ? 'isHeadersControlsMobile' : 'isHeadersControls'
            this.setAndPersistSetting(key, !currentResolved, { sync: !isMobileDevice })
        },

        openModal(title, component, params = {}) {
            if (typeof document !== 'undefined' && document.activeElement) {
                this.focusedElementBeforeModal = document.activeElement
            }
            if (this.isModalVisible) {
                this.modalTitle = title
                this.modalContent = markRaw(component)
                this.params = params
                this.onBeforeCloseStack = []
                return
            }
            this.isModalVisible = true
            this.modalTitle = title
            this.modalContent = markRaw(component)
            this.params = params
            this.pushHistory()
        },
        openPreview(node, url) {
            this.isPreviewVisible = true
            this.previewNode = node
            this.previewUrl = url
        },
        closePreview() {
            if (this.previewUrl && this.previewUrl.startsWith('blob:')) {
                URL.revokeObjectURL(this.previewUrl)
            }
            this.isPreviewVisible = false
            this.previewNode = null
            this.previewUrl = ''
        },
        closeModal(options = {}) {
            if (!this.isModalVisible) return
            // Execute all onBeforeClose handlers from stack in reverse order (LIFO)
            for (let i = this.onBeforeCloseStack.length - 1; i >= 0; i--) {
                if (this.onBeforeCloseStack[i] && !this.onBeforeCloseStack[i]()) {
                    return
                }
            }
            this.isModalVisible = false
            this.modalTitle = ''
            this.modalContent = null
            this.params = {}
            this.onBeforeCloseStack = []
            if (
                this.focusedElementBeforeModal &&
                typeof this.focusedElementBeforeModal.focus === 'function'
            ) {
                const el = this.focusedElementBeforeModal
                this.focusedElementBeforeModal = null
                setTimeout(() => {
                    el.focus()
                }, 50)
            }
            if (options && options.skipHistory) {
                if (this.historyStackCount > 0) {
                    this.historyStackCount--
                }
                return
            }
            if (!this.isClosingFromPop) {
                this.closeProgrammatically()
            }
        },

        // Add a handler to the onBeforeClose stack
        pushOnBeforeCloseHandler(handler) {
            if (typeof handler === 'function') {
                this.onBeforeCloseStack.push(handler)
            }
        },

        // Remove a handler from the onBeforeClose stack
        popOnBeforeCloseHandler(handler) {
            const index = this.onBeforeCloseStack.indexOf(handler)
            if (index > -1) {
                this.onBeforeCloseStack.splice(index, 1)
            }
        },

        // History Stack Methods
        setupHistory() {
            if (typeof window === 'undefined') return
            if (popstateListener) return // already initialized

            popstateListener = () => {
                if (this.isProgrammaticPop) {
                    this.isProgrammaticPop = false
                    return
                }

                if (this.historyStackCount > 0) {
                    this.historyStackCount--
                    this.isClosingFromPop = true
                    this.closeLastOpenItem()
                    this.isClosingFromPop = false
                }
            }

            this.isHistoryInitialized = true
            window.addEventListener('popstate', popstateListener)
        },

        teardownHistory() {
            if (typeof window !== 'undefined' && popstateListener) {
                window.removeEventListener('popstate', popstateListener)
                popstateListener = null
            }
            this.isHistoryInitialized = false
        },

        pushHistory() {
            this.setupHistory()
            if (typeof window !== 'undefined') {
                const newUrl =
                    window.location.pathname +
                    window.location.search +
                    '#modal-' +
                    this.historyStackCount
                try {
                    const currentState = window.history.state || {}
                    window.history.pushState(
                        {
                            ...currentState,
                            isKiberoneModal: true,
                            index: this.historyStackCount
                        },
                        '',
                        newUrl
                    )
                    this.historyStackCount++
                } catch {
                    this.historyStackCount = 0
                    this.isProgrammaticPop = false
                }
            }
        },

        closeProgrammatically() {
            if (this.historyStackCount <= 0) return

            if (typeof window === 'undefined') {
                this.historyStackCount--
                return
            }

            // Keep counter in sync with browser history: decrement only for modal hash entries.
            if (!window.location.hash.startsWith('#modal-')) {
                this.isProgrammaticPop = false
                return
            }

            this.isProgrammaticPop = true
            this.historyStackCount--
            window.history.back()
        },

        closeMobileMenuOnNavigation() {
            if (this.isMobileHeadMenuOpen) {
                this.isMobileHeadMenuOpen = false
                if (this.historyStackCount > 0) {
                    this.historyStackCount--
                }
            }
        },

        async closeLastOpenItem() {
            const { useConfirm } = await import('@/shared/lib/composables/useConfirm.js')
            const confirmApi = useConfirm()
            const { useErrorModalStore } = await import('@/app/stores/interface/errorModalStore.js')
            const errorStore = useErrorModalStore()
            const { useToastStore } = await import('@/app/stores/interface/toastStore.js')
            const toastStore = useToastStore()

            if (confirmApi.state.isOpen) {
                confirmApi.handleCancel()
            } else if (errorStore.isErrorModalVisible) {
                errorStore.closeErrorModal()
            } else if (toastStore.isShowing) {
                toastStore.closeCurrent()
            } else if (this.activeMobileSubPage) {
                this.activeMobileSubPage = null
            } else if (this.activeCategoryPage) {
                this.activeCategoryPage = null
            } else if (this.isModalVisible) {
                this.closeModal()
            } else if (this.isFilterOpen) {
                this.isFilterOpen = false
            } else if (this.isDatepickerOpen) {
                this.isDatepickerOpen = false
            } else if (this.isMenuOpenRight) {
                this.isMenuOpenRight = false
            } else if (this.isMenuOpenLeft) {
                this.isMenuOpenLeft = false
            } else if (this.isMobileHeadMenuOpen) {
                this.isMobileHeadMenuOpen = false
            }
        },

        setCategoryPage(page) {
            if (page) {
                this.activeCategoryPage = page
                this.pushHistory()
            } else {
                this.activeCategoryPage = null
                if (!this.isClosingFromPop) {
                    this.closeProgrammatically()
                }
            }
        },

        setSubPage(page) {
            if (page) {
                this.activeMobileSubPage = page
                this.pushHistory()
            } else {
                this.activeMobileSubPage = null
                if (!this.isClosingFromPop) {
                    this.closeProgrammatically()
                }
            }
        },
        resetBeforeClose() {
            this.onBeforeCloseStack = []
        },

        setAndPersistSetting(key, value, { sync = true, apply = null } = {}) {
            if (!Object.prototype.hasOwnProperty.call(this, key)) return false

            this[key] = value
            if (typeof apply === 'function') apply(value)
            if (key === 'isNotificationSoundEnabled') {
                syncSystemSoundsEnabled(value === true)
            }
            if (key === 'isHapticsEnabled') {
                syncHapticsEnabled(value === true)
            }
            if (key === 'isHapticAudioEnabled') {
                syncHapticAudioEnabled(value === true)
            }

            this.saveStateToLocalStorage()
            if (sync && DATABASE_SETTING_KEYS.includes(key)) {
                this.syncWithDatabase()
            }
            return true
        },

        closeSetting(key) {
            if (Object.prototype.hasOwnProperty.call(this, key)) {
                const wasOpen = this[key]
                this.setAndPersistSetting(key, false)

                if (wasOpen && HISTORY_SETTING_KEYS.includes(key) && !this.isClosingFromPop) {
                    this.closeProgrammatically()
                }
            }
        },

        toggleSetting(key) {
            if (Object.prototype.hasOwnProperty.call(this, key)) {
                const nextValue = !this[key]
                this.setAndPersistSetting(key, nextValue)

                if (HISTORY_SETTING_KEYS.includes(key)) {
                    if (nextValue) {
                        this.pushHistory()
                    } else if (!this.isClosingFromPop) {
                        this.closeProgrammatically()
                    }
                }
            }
        },

        applyTransitionSpeed(speed) {
            let speedVal = '0.3s'
            if (speed === 'disabled') speedVal = '0s'
            else if (speed === 'fast') speedVal = '0.15s'
            else if (speed === 'slow') speedVal = '0.6s'

            document.documentElement.style.setProperty('--app-transition-speed', speedVal)
            document.documentElement.setAttribute(
                'data-animations',
                speed === 'disabled' ? 'false' : 'true'
            )
        },

        setTransitionSpeed(speed) {
            this.setAndPersistSetting('transitionSpeed', speed, {
                apply: (value) => this.applyTransitionSpeed(value)
            })
        },

        applyUiRadius(radius = this.uiRadius) {
            const safe = normalizeUiShapePx(radius)
            if (typeof document !== 'undefined') {
                document.documentElement.style.setProperty('--ui-radius', `${safe}px`)
            }
        },

        applyUiScale(scale = this.uiScale) {
            const safe = normalizeUiScale(scale)
            if (typeof document !== 'undefined') {
                const factor = Math.round((safe / 100) * 1000) / 1000
                document.documentElement.style.setProperty('--ui-scale', String(factor))
            }
        },

        applyUiShapeSettings(radius = this.uiRadius, scale = this.uiScale) {
            this.applyUiRadius(radius)
            this.applyUiScale(scale)
        },

        setUiRadius(radius) {
            const safe = normalizeUiShapePx(radius)
            return this.setAndPersistSetting('uiRadius', safe, {
                apply: (value) => this.applyUiRadius(value)
            })
        },

        setUiScale(scale) {
            const safe = normalizeUiScale(scale)
            return this.setAndPersistSetting('uiScale', safe, {
                apply: (value) => this.applyUiScale(value)
            })
        },

        resetUiShapeSettings() {
            this.uiRadius = UI_SHAPE_BASE_PX
            this.uiScale = UI_SCALE_DEFAULT
            this.applyUiShapeSettings()
            this.saveStateToLocalStorage()
            this.syncWithDatabase()
        },

        playNotificationSound() {
            if (!this.isNotificationSoundEnabled) return

            try {
                const ctx = getAppAudioContext()
                if (!ctx) return
                if (ctx.state !== 'running') return

                // We create a pleasant soft premium two-tone synth chime (e.g. C5 followed by E5)
                const playTone = (freq, startTime, duration) => {
                    const osc = ctx.createOscillator()
                    const gainNode = ctx.createGain()

                    osc.type = 'sine'
                    osc.frequency.setValueAtTime(freq, startTime)

                    gainNode.gain.setValueAtTime(0, startTime)
                    gainNode.gain.linearRampToValueAtTime(0.045, startTime + 0.05)
                    gainNode.gain.exponentialRampToValueAtTime(0.0001, startTime + duration)

                    osc.connect(gainNode)
                    gainNode.connect(ctx.destination)

                    osc.start(startTime)
                    osc.stop(startTime + duration)
                }

                const now = ctx.currentTime
                playTone(523.25, now, 0.4) // C5
                playTone(659.25, now + 0.08, 0.5) // E5
            } catch {
                // Silent fail: notification sound must not surface diagnostics.
            }
        },

        setNotificationDuration(duration) {
            this.setAndPersistSetting('notificationDuration', duration)
        },

        syncWithDatabase() {
            const userStore = useUserStore()
            const themeStore = useThemeStore()

            this.saveStateToLocalStorage()

            const settings = DATABASE_SETTING_KEYS.reduce(
                (acc, key) => {
                    acc[key] = this[key]
                    return acc
                },
                { theme: themeStore.currentTheme }
            )

            return userStore.saveSettings(settings, { immediate: true })
        },

        loadSettingsFromObject(settings) {
            if (!settings) return

            if (typeof settings === 'string') {
                try {
                    settings = JSON.parse(settings)
                } catch (e) {
                    void e
                    return
                }
            }

            const hasRadiusSetting = Object.prototype.hasOwnProperty.call(settings, 'uiRadius')
            const legacyPx =
                settings[LEGACY_UI_SHAPE_SCALE_KEY] !== undefined
                    ? migrateLegacyUiShapeScale(settings[LEGACY_UI_SHAPE_SCALE_KEY])
                    : null

            if (!hasRadiusSetting && legacyPx !== null) {
                this.uiRadius = legacyPx
            }

            DATABASE_SETTING_KEYS.forEach((key) => {
                if (Object.prototype.hasOwnProperty.call(settings, key)) {
                    this[key] = settings[key]
                }
            })
            this.uiRadius = normalizeUiShapePx(this.uiRadius)
            this.uiScale = normalizeUiScale(this.uiScale)

            syncSystemSoundsEnabled(this.isNotificationSoundEnabled === true)
            if (typeof this.isHapticsEnabled === 'boolean') {
                syncHapticsEnabled(this.isHapticsEnabled)
            }
            if (typeof this.isHapticAudioEnabled === 'boolean') {
                syncHapticAudioEnabled(this.isHapticAudioEnabled)
            }

            if (settings.theme) {
                const themeStore = useThemeStore()
                themeStore.setTheme(settings.theme)
            }

            if (settings.transitionSpeed) {
                this.applyTransitionSpeed(settings.transitionSpeed)
            }
            this.applyUiShapeSettings()
        },

        openDatepicker() {
            this.isDatepickerOpen = true
            this.pushHistory()
        },

        closeDatepicker() {
            this.isDatepickerOpen = false
            if (!this.isClosingFromPop) {
                this.closeProgrammatically()
            }
        },

        toggleDatepicker() {
            this.toggleSetting('isDatepickerOpen')
        },

        toggleDatepickerBtn() {
            this.toggleSetting('isDatepickerToggle')
        },

        openFullscreen() {
            this.isFullScreen = true
        },

        closeFullscreen() {
            this.isFullScreen = false
        },

        resetOnLogout() {
            if (typeof window !== 'undefined' && this.historyStackCount > 0) {
                try {
                    window.history.go(-this.historyStackCount)
                } catch (e) {
                    void e
                }
            }
            this.teardownHistory()
            this.isModalVisible = false
            this.modalTitle = ''
            this.modalContent = null
            this.isMobileHeadMenuOpen = false
            this.isMenuOpenRight = false
            this.isMenuOpenLeft = false
            this.isFilterOpen = false
            this.isDatepickerOpen = false
            this.isFullScreen = false
            this.activeCategoryPage = null
            this.activeMobileSubPage = null
            this.historyStackCount = 0
            this.params = {}
            this.onBeforeCloseStack = []
        },

        saveStateToLocalStorage() {
            LOCAL_SETTING_KEYS.forEach((key) => {
                safeLocalStorageSet(key, JSON.stringify(this[key]))
            })
        },

        loadStateFromLocalStorage() {
            const hasSavedRadius = safeLocalStorageGet('uiRadius') !== null
            LOCAL_SETTING_KEYS.forEach((key) => {
                const saved = safeLocalStorageGet(key)
                if (saved !== null) {
                    this[key] = parseStoredSetting(saved)
                }
            })

            const legacyScaleSaved = safeLocalStorageGet(LEGACY_UI_SHAPE_SCALE_KEY)
            const legacyPx =
                legacyScaleSaved !== null
                    ? migrateLegacyUiShapeScale(parseStoredSetting(legacyScaleSaved))
                    : null

            if (!hasSavedRadius && legacyPx !== null) {
                this.uiRadius = legacyPx
            }
            this.uiRadius = normalizeUiShapePx(this.uiRadius)
            this.uiScale = normalizeUiScale(this.uiScale)

            if (migrateNotificationSoundDefaults()) {
                this.isNotificationSoundEnabled = false
                this.isHapticAudioEnabled = false
            }

            syncSystemSoundsEnabled(this.isNotificationSoundEnabled === true)
            if (typeof this.isHapticsEnabled === 'boolean') {
                syncHapticsEnabled(this.isHapticsEnabled)
            }
            if (typeof this.isHapticAudioEnabled === 'boolean') {
                syncHapticAudioEnabled(this.isHapticAudioEnabled)
            }
            this.applyTransitionSpeed(this.transitionSpeed || 'normal')
            this.applyUiShapeSettings()
        },

        resetBackgroundSettings() {
            this.bgType = 'combined'
            this.bgAudioReactive = false
            this.bgSensitivity = 1.2
            this.bgVisRadius = 80
            this.bgVisBarLength = 100
            this.bgVisBarWidth = 3
            this.bgVisAudioCount = 128
            this.bgVisColorType = 'rainbow'
            this.bgVisCustomColor = DEFAULT_ACCENT
            this.bgVisAutoRotate = true
            this.bgVisRotateSpeed = 0.5
            this.bgVisBassShake = true
            this.bgVisBassIntensity = 10
            this.bgVisParticles = true
            this.bgVisParticleCount = 150
            this.bgVisParticleStyle = 1
            this.bgVisShowClock = true
            this.bgVisShowText = false
            this.bgVisTextString = 'KiberOne'
            this.bgWaveSpeed = 0.22
            this.bgWaveInnerLines = 41
            this.bgWaveOuterLines = 16
            this.bgWaveWarp = 0.26
            this.bgWaveRotation = -37
            this.bgWaveEdgeFade = 0
            this.bgWaveColorCycle = '#ffffff'
            this.bgWaveColorType = 'theme'
            this.bgWaveCustomColor = DEFAULT_ACCENT
            this.bgWaveBrightness = 1.0
            this.bgRefractionEnabled = true
            this.bgRefractionRadius = 165
            this.bgRefractionStrength = 0.2
            this.bgRefractionFalloff = 1.5
            this.bgRefractionSmooth = 0.03
            this.itemsPerPage = 100
            this.uiRadius = UI_SHAPE_BASE_PX
            this.uiScale = UI_SCALE_DEFAULT
            this.applyUiShapeSettings()

            this.saveStateToLocalStorage()
            this.syncWithDatabase()
        }
    }
})

// themeStore must not import modalStore back (that would be a circular
// dependency), so it notifies this listener after a theme change instead.
setThemeChangedListener(() => useModalStore().syncWithDatabase())
