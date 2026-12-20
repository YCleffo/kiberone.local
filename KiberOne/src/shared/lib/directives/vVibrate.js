/**
 * ============================================================================
 * GOOGLE MATERIAL 3 / PIXEL HAPTIC ENGINE & VUE DIRECTIVE (v-vibrate)
 * ============================================================================
 *
 * High-fidelity haptic feedback system tailored specifically for:
 *  - Google Pixel (LRA Linear Resonant Actuator: ultra-crisp micro-pulses 1-6ms)
 *  - Samsung Galaxy (Wideband LRA / ERM tuned transient curves)
 *  - Generic Android (Standard motor ramp-up curves 8-25ms)
 *  - Apple iPhone / iOS (Safari WebKit Taptic simulation via AudioContext & switch tricks)
 *
 * Features:
 *  - Complete Android 14/15 & Material Design Haptic Constants
 *  - Hardware & OS detection with dynamic waveform profiling
 *  - Web Audio API acoustic-tactile synthesizer for iOS Safari fallback
 *  - Touch move / scroll cancellation (doesn't vibrate while scrolling)
 *  - Intensity scaler, throttle / debounce, reduced-motion accessibility check
 *  - Full Vue 3 directive support (modifiers, arguments, objects, patterns)
 *  - Global background listener for buttons & interactive elements
 *
 * @author Google DeepMind / Antigravity
 * @version 3.0.0
 * ============================================================================
 */

import { DeviceFamily, detector } from './haptics/device.js'
import { BASE_PATTERNS } from './haptics/patterns.js'
import { iosTapticSwitch, audioHaptic } from './haptics/drivers.js'

// ----------------------------------------------------------------------------
// 4. HAPTIC ENGINE CORE
// ----------------------------------------------------------------------------

const safeGetBool = (key, defaultVal = true) => {
    if (typeof window === 'undefined') return defaultVal
    try {
        const val = localStorage.getItem(key)
        return val !== null ? JSON.parse(val) === true : defaultVal
    } catch {
        return defaultVal
    }
}

class HapticEngine {
    constructor() {
        this._enabled = safeGetBool('isHapticsEnabled', true)
        this._audioClickEnabled = safeGetBool('isHapticAudioEnabled', false)
        this._isPaused = false
        this._intensity = 1.0 // 0.1 to 2.0 multiplier
        this._lastTriggerTime = 0
        this._minIntervalMs = 25 // Global throttle to prevent vibration stutter
    }

    get isEnabled() {
        return this._enabled && !this._isPaused && !detector.info.reducedMotion
    }

    get isAudioClickEnabled() {
        return this._audioClickEnabled && !this._isPaused
    }

    get isPaused() {
        return this._isPaused
    }

    pause() {
        this._isPaused = true
    }

    resume() {
        this._isPaused = false
    }

    setGlobalEnabled(state) {
        this._enabled = Boolean(state)
    }

    setAudioClickEnabled(state) {
        this._audioClickEnabled = Boolean(state)
    }

    setIntensity(multiplier) {
        this._intensity = Math.max(0.1, Math.min(2.0, Number(multiplier) || 1.0))
    }

    /**
     * Resolve a pattern for the current device.
     */
    resolvePattern(presetOrPattern) {
        const family = detector.family

        // 1. Array of durations [ms, pause, ms, ...]
        if (Array.isArray(presetOrPattern)) {
            return this._scalePattern(presetOrPattern)
        }

        // 2. Direct numeric duration
        if (typeof presetOrPattern === 'number') {
            if (presetOrPattern <= 0.000000000001) return [0]
            const sanitized = Math.max(1, Math.round(presetOrPattern))
            return this._scalePattern([sanitized])
        }

        // 3. String preset name
        if (typeof presetOrPattern === 'string') {
            const entry = BASE_PATTERNS[presetOrPattern]
            if (entry) {
                const targetPattern = entry[family] || entry[DeviceFamily.GENERIC_ANDROID] || [1]
                return this._scalePattern(targetPattern)
            }
            return this._scalePattern([1])
        }

        // 4. Configuration object
        if (typeof presetOrPattern === 'object' && presetOrPattern !== null) {
            if (presetOrPattern.pattern) {
                return this._scalePattern(presetOrPattern.pattern)
            }
            if (presetOrPattern.duration) {
                const dur = Number(presetOrPattern.duration) || 0
                if (dur <= 0.000000000001) return [0]
                const sanitized = Math.max(1, Math.round(dur))
                return this._scalePattern([sanitized])
            }
            if (presetOrPattern.type) {
                return this.resolvePattern(presetOrPattern.type)
            }
        }

        // Default soft tap -> 1ms dry
        return [1]
    }

    _scalePattern(pattern) {
        if (!Array.isArray(pattern)) return [1]

        return pattern.map((val, idx) => {
            const numericVal = Number(val) || 0
            if (numericVal <= 0.000000000001) return 0
            if (idx % 2 === 0) {
                const scaled = numericVal * this._intensity
                return Math.max(1, Math.round(scaled))
            }
            // Pause duration between pulses
            return Math.max(1, Math.round(numericVal))
        })
    }

    /**
     * Trigger haptic and tactile audio feedback.
     * Clicks/taps use clean dry 1ms pulse + 10% sub-bass click.
     * Error/modals use the "Живое сердцебиение" pattern.
     */
    trigger(presetOrPattern = 'click', options = {}) {
        const now = Date.now()
        const throttle = options.throttle || this._minIntervalMs
        if (now - this._lastTriggerTime < throttle) {
            return false
        }
        this._lastTriggerTime = now

        const typeName =
            typeof presetOrPattern === 'string' ? presetOrPattern : options.type || 'click'

        const isClickType =
            typeName === 'click' ||
            typeName === 'tick' ||
            typeName === 'tap' ||
            typeName === 'soft' ||
            typeName === 'selection' ||
            typeName === 'keyboard'

        if (this.isAudioClickEnabled && isClickType) {
            audioHaptic.playClick(0.04)
        }

        // 2. Hardware vibration
        if (!this.isEnabled) {
            return false
        }

        // Absolute silence if 0
        if (presetOrPattern === 0 || presetOrPattern === '0') {
            this.cancel()
            return true
        }

        if (detector.hasVibrator) {
            try {
                // For click types, execute pure dry 1ms pulse without trailing artifacts
                if (
                    isClickType &&
                    typeof presetOrPattern !== 'object' &&
                    !Array.isArray(presetOrPattern)
                ) {
                    navigator.vibrate([1])
                    return true
                }

                const pattern = this.resolvePattern(presetOrPattern)
                navigator.vibrate(pattern)
                return true
            } catch {
                // Ignore vibration failure
            }
        }

        // 3. iOS Taptic Engine trigger
        if (detector.isIOS) {
            iosTapticSwitch.trigger()
            return true
        }

        return false
    }

    cancel() {
        if (detector.hasVibrator) {
            try {
                navigator.vibrate(0)
            } catch {
                // Ignore cancel failure
            }
        }
    }

    // Convenience trigger methods
    tick() {
        return this.trigger('tick')
    }

    click() {
        return this.trigger('click')
    }

    soft() {
        return this.trigger('soft')
    }

    rigid() {
        return this.trigger('rigid')
    }

    selection() {
        return this.trigger('selection')
    }

    light() {
        return this.trigger('light')
    }

    medium() {
        return this.trigger('medium')
    }

    heavy() {
        return this.trigger('heavy')
    }

    confirm() {
        return this.trigger('confirm')
    }

    success() {
        return this.trigger('confirm')
    }

    warning() {
        return this.trigger('warning')
    }

    reject() {
        return this.trigger('reject')
    }

    error() {
        return this.trigger('error')
    }

    toggle(isOn = true) {
        return this.trigger(isOn ? 'toggle_on' : 'toggle_off')
    }

    longpress() {
        return this.trigger('longpress')
    }

    doubleTap() {
        return this.trigger('double_tap')
    }

    bounce() {
        return this.trigger('bounce')
    }

    pop() {
        return this.trigger('pop')
    }

    keyboard() {
        return this.trigger('keyboard')
    }
}

export const haptic = new HapticEngine()
export const vibrate = (presetOrPattern, options) => haptic.trigger(presetOrPattern, options)

export const syncHapticsEnabled = (enabled) => {
    haptic.setGlobalEnabled(enabled === true)
}

export const syncHapticAudioEnabled = (enabled) => {
    haptic.setAudioClickEnabled(enabled === true)
}

// ----------------------------------------------------------------------------
// 5. GLOBAL INTERACTIVE LISTENER (Material Design Default)
// ----------------------------------------------------------------------------

if (typeof window !== 'undefined') {
    if (window.__kiberone_haptic_pointerdown__) {
        window.removeEventListener('pointerdown', window.__kiberone_haptic_pointerdown__)
    }

    const onPointerDown = (e) => {
        if (!e.isTrusted) return
        if (e.button !== 0) return // Only primary click
        if (haptic.isPaused) return

        // Always skip auto-vibration on calibration / test pages!
        if (
            typeof window !== 'undefined' &&
            (window.location.pathname.includes('vibration') ||
                window.location.hash.includes('vibration'))
        ) {
            return
        }

        const target = e.target
        if (!target || typeof target.closest !== 'function') return

        // Skip if target or any ancestor is marked to ignore vibration
        if (target.closest('[data-vibrate-ignore]')) {
            return
        }

        const interactive = target.closest(
            'button, .btn, .clickable, [role="button"], a.btn, .vibrate-trigger, .nav__link, .tab-btn'
        )
        if (!interactive) return

        // If element has custom directive or ignore attribute, skip auto-vibration
        if (
            interactive.hasAttribute('data-vibrate-directive') ||
            interactive.hasAttribute('data-vibrate-ignore')
        ) {
            return
        }

        // Disabled check
        if (
            interactive.disabled ||
            interactive.classList.contains('disabled') ||
            interactive.getAttribute('aria-disabled') === 'true'
        ) {
            return
        }

        // Trigger ultra-light micro tick
        haptic.trigger('tick', { throttle: 100 })
    }

    window.__kiberone_haptic_pointerdown__ = onPointerDown
    window.addEventListener('pointerdown', onPointerDown, { passive: true })

    if (import.meta.hot) {
        import.meta.hot.dispose(() => {
            if (window.__kiberone_haptic_pointerdown__) {
                window.removeEventListener('pointerdown', window.__kiberone_haptic_pointerdown__)
                window.__kiberone_haptic_pointerdown__ = null
            }
        })
    }
}

// ----------------------------------------------------------------------------
// 6. VUE DIRECTIVE (v-vibrate)
// ----------------------------------------------------------------------------

function resolveDirectiveConfig(binding) {
    let type = 'click'
    let delay = 0
    let throttle = 40
    let eventName = 'pointerdown'

    // 1. Argument support: v-vibrate:tick, v-vibrate:confirm, v-vibrate:error
    if (binding.arg) {
        type = binding.arg
    }

    // 2. Modifiers support:
    // Type modifiers: .tick, .soft, .click, .rigid, .confirm, .success, .warning, .error, .reject, .heavy, .light, .medium, .pop, .toggle
    // Event modifiers: .pointerdown, .click, .touchend, .longpress
    if (binding.modifiers) {
        const mods = binding.modifiers

        // Presets
        if (mods.tick) type = 'tick'
        else if (mods.soft) type = 'soft'
        else if (mods.click) type = 'click'
        else if (mods.rigid) type = 'rigid'
        else if (mods.confirm || mods.success) type = 'confirm'
        else if (mods.warning) type = 'warning'
        else if (mods.error || mods.reject) type = 'reject'
        else if (mods.heavy) type = 'heavy'
        else if (mods.light) type = 'light'
        else if (mods.medium) type = 'medium'
        else if (mods.pop) type = 'pop'
        else if (mods.keyboard) type = 'keyboard'
        else if (mods.selection) type = 'selection'

        // Events
        if (mods.click) eventName = 'click'
        else if (mods.up || mods.pointerup) eventName = 'pointerup'
        else if (mods.touchend) eventName = 'touchend'
        else if (mods.change) eventName = 'change'
    }

    // 3. Value override
    const val = binding.value
    if (typeof val === 'string') {
        type = val
    } else if (Array.isArray(val) || typeof val === 'number') {
        type = val
    } else if (typeof val === 'object' && val !== null) {
        if (val.type) type = val.type
        if (val.pattern) type = val.pattern
        if (val.duration) type = val.duration
        if (val.delay) delay = Number(val.delay) || 0
        if (val.throttle) throttle = Number(val.throttle) || 40
        if (val.event) eventName = val.event
    }

    return { type, delay, throttle, eventName }
}

const vVibrate = {
    mounted(el, binding) {
        el.setAttribute('data-vibrate-directive', 'true')

        let timer = null
        let startX = 0
        let startY = 0
        let moved = false

        const triggerHaptic = () => {
            const config = resolveDirectiveConfig(binding)
            haptic.trigger(config.type, { throttle: config.throttle })
        }

        const onPointerDown = (e) => {
            if (e.button !== undefined && e.button !== 0) return

            // Disabled check
            if (
                el.disabled ||
                el.classList.contains('disabled') ||
                el.getAttribute('aria-disabled') === 'true'
            ) {
                return
            }

            moved = false
            startX = e.clientX || 0
            startY = e.clientY || 0

            const config = resolveDirectiveConfig(binding)
            if (config.delay > 0) {
                timer = setTimeout(() => {
                    if (!moved) triggerHaptic()
                }, config.delay)
            } else {
                triggerHaptic()
            }
        }

        const onPointerMove = (e) => {
            if (timer) {
                const currentX = e.clientX || 0
                const currentY = e.clientY || 0
                const deltaX = Math.abs(currentX - startX)
                const deltaY = Math.abs(currentY - startY)

                // Cancel if finger moved more than 10px (scrolling)
                if (deltaX > 10 || deltaY > 10) {
                    moved = true
                    clearTimeout(timer)
                }
            }
        }

        const onPointerUp = () => {
            if (timer) {
                clearTimeout(timer)
            }
        }

        const config = resolveDirectiveConfig(binding)

        if (config.eventName === 'click') {
            el.addEventListener('click', triggerHaptic, { passive: true })
            el.__cleanup__ = () => {
                el.removeEventListener('click', triggerHaptic)
            }
        } else if (config.eventName === 'change') {
            el.addEventListener('change', triggerHaptic, { passive: true })
            el.__cleanup__ = () => {
                el.removeEventListener('change', triggerHaptic)
            }
        } else {
            el.addEventListener('pointerdown', onPointerDown, { passive: true })
            el.addEventListener('pointermove', onPointerMove, { passive: true })
            el.addEventListener('pointerup', onPointerUp, { passive: true })
            el.addEventListener('pointercancel', onPointerUp, { passive: true })

            el.__cleanup__ = () => {
                el.removeEventListener('pointerdown', onPointerDown)
                el.removeEventListener('pointermove', onPointerMove)
                el.removeEventListener('pointerup', onPointerUp)
                el.removeEventListener('pointercancel', onPointerUp)
            }
        }
    },

    unmounted(el) {
        if (el.__cleanup__) {
            el.__cleanup__()
            delete el.__cleanup__
        }
    }
}

// Attach engine & presets to directive object for direct access
vVibrate.engine = haptic
vVibrate.detector = detector
vVibrate.presets = BASE_PATTERNS
vVibrate.trigger = (preset, opts) => haptic.trigger(preset, opts)

if (typeof window !== 'undefined') {
    window.vibrate = vibrate
    window.haptic = haptic
    window.audioHaptic = audioHaptic
    window.testVibrate = (ms = 1) => {
        const val = Math.max(1, Math.round(Number(ms) || 1))
        try {
            navigator.vibrate([val])
        } catch {
            // ignore test failure
        }
    }
}

export default vVibrate
