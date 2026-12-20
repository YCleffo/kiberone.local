// ----------------------------------------------------------------------------
// 1. DEVICE & HARDWARE DETECTION
// ----------------------------------------------------------------------------

const DeviceFamily = Object.freeze({
    PIXEL: 'pixel',
    SAMSUNG: 'samsung',
    XIAOMI: 'xiaomi',
    GENERIC_ANDROID: 'generic_android',
    IOS: 'ios',
    DESKTOP: 'desktop',
    UNKNOWN: 'unknown'
})

class DeviceDetector {
    constructor() {
        this._info = this._detect()
    }

    _detect() {
        if (typeof window === 'undefined' || typeof navigator === 'undefined') {
            return {
                family: DeviceFamily.UNKNOWN,
                isPixel: false,
                isSamsung: false,
                isXiaomi: false,
                isIOS: false,
                isAndroid: false,
                hasVibrator: false,
                reducedMotion: false,
                touchCapable: false
            }
        }

        const ua = (navigator.userAgent || '').toLowerCase()
        const platform = (navigator.platform || '').toLowerCase()
        const maxTouchPoints = navigator.maxTouchPoints || 0
        const touchCapable = 'ontouchstart' in window || maxTouchPoints > 0

        // 1. Check iOS / iPadOS
        const isIOS = /iphone|ipad|ipod/.test(ua) || (platform === 'macintel' && maxTouchPoints > 1) // iPadOS Safari

        // 2. Check Android
        const isAndroid = /android/.test(ua)

        // 3. Detect Google Pixel
        // Pixel devices report "Pixel", "Pixel XL", "Pixel 2..9", "Pixel Fold", etc.
        const isPixel =
            isAndroid &&
            (/\bpixel\b/.test(ua) ||
                (navigator.userAgentData &&
                    navigator.userAgentData.brands &&
                    navigator.userAgentData.brands.some((b) => /pixel/i.test(b.brand))))

        // 4. Detect Samsung
        const isSamsung = isAndroid && /samsung|sm-[a-z0-9]+|gt-[a-z0-9]+|samsungbrowser/.test(ua)

        // 5. Detect Xiaomi / Redmi / POCO
        const isXiaomi = isAndroid && /redmi|miui|xiaomi|poco\b/.test(ua)

        let family = DeviceFamily.UNKNOWN
        if (isPixel) {
            family = DeviceFamily.PIXEL
        } else if (isSamsung) {
            family = DeviceFamily.SAMSUNG
        } else if (isXiaomi) {
            family = DeviceFamily.XIAOMI
        } else if (isAndroid) {
            family = DeviceFamily.GENERIC_ANDROID
        } else if (isIOS) {
            family = DeviceFamily.IOS
        } else if (!touchCapable) {
            family = DeviceFamily.DESKTOP
        }

        const hasVibrator = 'vibrate' in navigator && typeof navigator.vibrate === 'function'

        const reducedMotion =
            typeof window.matchMedia === 'function'
                ? window.matchMedia('(prefers-reduced-motion: reduce)').matches
                : false

        return {
            family,
            isPixel,
            isSamsung,
            isXiaomi,
            isIOS,
            isAndroid,
            hasVibrator,
            reducedMotion,
            touchCapable
        }
    }

    get info() {
        return this._info
    }

    get isPixel() {
        return this._info.isPixel
    }

    get isSamsung() {
        return this._info.isSamsung
    }

    get isIOS() {
        return this._info.isIOS
    }

    get isAndroid() {
        return this._info.isAndroid
    }

    get family() {
        return this._info.family
    }

    get hasVibrator() {
        return this._info.hasVibrator
    }
}

const detector = new DeviceDetector()

export { DeviceFamily, detector }
