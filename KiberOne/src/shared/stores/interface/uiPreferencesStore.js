import { defineStore } from 'pinia'
import { setThemeChangedListener, useThemeStore } from '@/shared/stores/themeStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { DEFAULT_ACCENT } from '@/shared/theme/palette.js'
import {
    getAppAudioContext,
    migrateNotificationSoundDefaults,
    syncSystemSoundsEnabled
} from '@/shared/lib/systemAudio.js'
import { syncHapticsEnabled, syncHapticAudioEnabled } from '@/shared/lib/directives/vVibrate.js'

const UI_SHAPE_BASE_PX = 12
const UI_SHAPE_MIN_PX = 0
const UI_SHAPE_MAX_PX = 24
const UI_SCALE_MIN = 75
const UI_SCALE_MAX = 125
const UI_SCALE_DEFAULT = 100
export const DEFAULT_BASS_INTENSITY = 10
const LEGACY_UI_SHAPE_SCALE_KEY = 'uiShapeScale'
const RETIRED_LOCAL_SETTINGS = [
    'allow_audio_calls',
    'allow_video_calls',
    'allow_screen_share',
    'deviceViewMode',
    'deviceGridDensity',
    'deviceShowOffline',
    'deviceShowRevoked',
    'deviceAutoRefresh',
    'timeColumn',
    'symbolColumn',
    'speedColumn',
    'accuracyColumn',
    'wordColumn',
    'trainerColumn',
    'bgType',
    'bgVisRadius',
    'bgVisBarLength',
    'bgVisBarWidth',
    'bgVisAudioCount',
    'bgVisColorType',
    'bgVisCustomColor',
    'bgVisAutoRotate',
    'bgVisRotateSpeed',
    'bgVisParticles',
    'bgVisParticleCount',
    'bgVisParticleStyle',
    'bgVisShowClock',
    'bgVisShowText',
    'bgVisTextString',
    'uiPadding',
    'uiPaddingMode'
]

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

export const normalizeBassIntensity = (value) => {
    const numeric = Number(value)
    return value == null || !Number.isFinite(numeric)
        ? DEFAULT_BASS_INTENSITY
        : Math.min(100, Math.max(0, Math.round(numeric)))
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

const removeRetiredLocalSettings = () => {
    try {
        RETIRED_LOCAL_SETTINGS.forEach((key) => localStorage.removeItem(key))
        localStorage.removeItem(LEGACY_UI_SHAPE_SCALE_KEY)
    } catch {
        // Settings remain usable when browser storage is unavailable.
    }
}

const LOCAL_SETTING_KEYS = [
    'isHeadersControls',
    'isHeadersControlsMobile',
    'isDatepickerToggle',
    'calendarViewMode',
    'calendarGridSize',
    'isCompactRightMenuEnabled',
    'isBackVideo',
    'isCustomCursorEnabled',
    'transitionSpeed',
    'isNotificationSoundEnabled',
    'isHapticsEnabled',
    'isHapticAudioEnabled',
    'notificationDuration',
    'showNotificationPreviews',
    'showChatPreviews',
    'bgAudioReactive',
    'bgSensitivity',
    'bgVisBassShake',
    'bgVisBassIntensity',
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

let persistSettings = null

export function configureUiPreferencesPersistence(handler) {
    persistSettings = handler
}

export const uiPreferenceActions = {
    toggleHeadersSetting() {
        const isMobileDevice = typeof window !== 'undefined' && window.innerWidth <= 1040
        const currentResolved = this.resolvedHeadersControls
        const key = isMobileDevice ? 'isHeadersControlsMobile' : 'isHeadersControls'
        this.setAndPersistSetting(key, !currentResolved, { sync: !isMobileDevice })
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

        const saved = this.saveStateToLocalStorage()
        if (sync && DATABASE_SETTING_KEYS.includes(key)) {
            this.syncWithDatabase()
        } else if (LOCAL_SETTING_KEYS.includes(key)) {
            useToastStore().addToast({
                message: saved
                    ? 'Настройки сохранены'
                    : 'Не удалось сохранить настройки в браузере',
                groupKey: 'settings-saved'
            })
        }
        return true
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

    setUiRadius(radius, { persist = true } = {}) {
        const safe = normalizeUiShapePx(radius)
        if (!persist) {
            this.uiRadius = safe
            this.applyUiRadius(safe)
            return true
        }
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
        const numeric = Number(duration)
        if (!Number.isFinite(numeric) || numeric < 0) return
        this.setAndPersistSetting('notificationDuration', Math.min(60000, Math.round(numeric)))
    },

    syncWithDatabase() {
        const themeStore = useThemeStore()

        this.saveStateToLocalStorage()

        const settings = DATABASE_SETTING_KEYS.reduce(
            (acc, key) => {
                acc[key] = this[key]
                return acc
            },
            { theme: themeStore.currentTheme }
        )

        return persistSettings?.(settings, { immediate: true })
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
        if (!settings || typeof settings !== 'object') return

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
        this.bgVisBassIntensity = normalizeBassIntensity(this.bgVisBassIntensity)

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

        this.applyTransitionSpeed(this.transitionSpeed || 'normal')
        this.applyUiShapeSettings()
    },

    loadAccountSettings(settings) {
        let payload = settings
        if (typeof payload === 'string') {
            try {
                payload = JSON.parse(payload)
            } catch {
                payload = {}
            }
        }
        if (!payload || typeof payload !== 'object') payload = {}

        const defaults = createDefaultUiPreferences()
        DATABASE_SETTING_KEYS.forEach((key) => {
            this[key] = defaults[key]
        })
        if (!payload.theme) useThemeStore().resetTheme({ sync: false })
        this.loadSettingsFromObject(payload)
        this.saveStateToLocalStorage()
    },

    saveStateToLocalStorage() {
        let saved = true
        LOCAL_SETTING_KEYS.forEach((key) => {
            saved = safeLocalStorageSet(key, JSON.stringify(this[key])) && saved
        })
        return saved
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
            safeLocalStorageSet('uiRadius', JSON.stringify(legacyPx))
        }
        removeRetiredLocalSettings()
        this.uiRadius = normalizeUiShapePx(this.uiRadius)
        this.uiScale = normalizeUiScale(this.uiScale)
        this.bgVisBassIntensity = normalizeBassIntensity(this.bgVisBassIntensity)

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
        this.bgAudioReactive = false
        this.bgSensitivity = 1.2
        this.bgVisBassShake = true
        this.bgVisBassIntensity = DEFAULT_BASS_INTENSITY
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

const createDefaultUiPreferences = () => ({
    isDatepickerToggle: true,
    calendarViewMode: 'calendar',
    calendarGridSize: 'normal',
    isCompactRightMenuEnabled: true,
    isBackVideo: true,
    isHeadersControls: null,
    isHeadersControlsMobile: null,
    isCustomCursorEnabled: true,
    transitionSpeed: 'normal',
    uiRadius: UI_SHAPE_BASE_PX,
    uiScale: UI_SCALE_DEFAULT,
    isNotificationSoundEnabled: false,
    isHapticsEnabled: true,
    isHapticAudioEnabled: false,
    notificationDuration: 3000,
    showNotificationPreviews: true,
    showChatPreviews: true,
    bgAudioReactive: false,
    bgSensitivity: 1.2,
    bgVisBassShake: true,
    bgVisBassIntensity: DEFAULT_BASS_INTENSITY,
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
})

export const useUiPreferencesStore = defineStore('uiPreferences', {
    state: createDefaultUiPreferences,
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
        }
    },
    actions: {
        ...uiPreferenceActions,
        toggleSetting(key) {
            if (Object.prototype.hasOwnProperty.call(this, key))
                this.setAndPersistSetting(key, !this[key])
        }
    }
})

setThemeChangedListener(() => useUiPreferencesStore().syncWithDatabase())
