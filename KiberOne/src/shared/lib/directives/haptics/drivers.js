// ----------------------------------------------------------------------------
// 3. IOS TAPTIC ENGINE SWITCH & WEB AUDIO TACTILE CLICK SYNTHESIZER
// ----------------------------------------------------------------------------

/**
 * On iOS 17.4+ MobileSafari, triggering an invisible checkbox with `switch`
 * causes iOS to fire genuine physical Apple Taptic Engine feedback!
 */
class IOSTapticSwitchFallback {
    constructor() {
        this._label = null
        this._initialized = false
    }

    _ensureDOM() {
        if (this._initialized || typeof document === 'undefined') return
        const switchId = 'kiberone-ios-haptic-switch'
        let label = document.getElementById('kiberone-ios-haptic-label')
        if (!label) {
            label = document.createElement('label')
            label.id = 'kiberone-ios-haptic-label'
            label.setAttribute('for', switchId)
            label.style.position = 'fixed'
            label.style.top = '-9999px'
            label.style.left = '-9999px'
            label.style.opacity = '0'
            label.style.pointerEvents = 'none'
            label.setAttribute('aria-hidden', 'true')

            const input = document.createElement('input')
            input.type = 'checkbox'
            input.setAttribute('switch', '')
            input.id = switchId
            input.style.all = 'initial'
            input.style.appearance = 'auto'
            input.style.display = 'none'

            label.appendChild(input)
            document.body.appendChild(label)
        }
        this._label = label
        this._initialized = true
    }

    trigger() {
        if (typeof document === 'undefined') return false
        this._ensureDOM()
        if (this._label) {
            try {
                this._label.click()
                return true
            } catch {
                return false
            }
        }
        return false
    }
}

const iosTapticSwitch = new IOSTapticSwitchFallback()

/**
 * Web Audio sub-bass tactile acoustic synthesizer.
 * Synthesizes a soft mechanical micro-click (10% volume, 75Hz -> 35Hz drop over 8ms)
 * to accompany tactile clicks with an authentic physical switch feel.
 */
class AudioHapticDriver {
    constructor() {
        this._ctx = null
        this._initUnlock()
    }

    _getContext() {
        if (typeof window === 'undefined') return null
        if (!this._ctx) {
            const AudioCtx = window.AudioContext || window.webkitAudioContext
            if (AudioCtx) {
                this._ctx = new AudioCtx()
            }
        }
        if (this._ctx && this._ctx.state === 'suspended') {
            this._ctx.resume().catch(() => {})
        }
        return this._ctx
    }

    _initUnlock() {
        if (typeof window === 'undefined') return
        const unlock = () => {
            const ctx = this._getContext()
            if (ctx && ctx.state === 'suspended') {
                ctx.resume().catch(() => {})
            }
            window.removeEventListener('pointerdown', unlock, true)
            window.removeEventListener('touchstart', unlock, true)
        }
        window.addEventListener('pointerdown', unlock, { passive: true, capture: true })
        window.addEventListener('touchstart', unlock, { passive: true, capture: true })
    }

    playClick(power = 0.04, freq = 75, duration = 0.008) {
        const ctx = this._getContext()
        if (!ctx) return false

        try {
            const now = ctx.currentTime
            const osc = ctx.createOscillator()
            const gain = ctx.createGain()

            osc.type = 'sine'
            osc.frequency.setValueAtTime(freq, now)
            osc.frequency.exponentialRampToValueAtTime(35, now + duration)

            gain.gain.setValueAtTime(0.0001, now)
            gain.gain.exponentialRampToValueAtTime(power, now + 0.0015)
            gain.gain.exponentialRampToValueAtTime(0.0001, now + duration)

            osc.connect(gain)
            gain.connect(ctx.destination)

            osc.start(now)
            osc.stop(now + duration + 0.003)
            return true
        } catch {
            return false
        }
    }
}

const audioHaptic = new AudioHapticDriver()

export { iosTapticSwitch, audioHaptic }
