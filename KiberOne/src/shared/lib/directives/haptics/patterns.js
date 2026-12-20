import { DeviceFamily } from './device.js'

// ----------------------------------------------------------------------------
// 2. GOOGLE MATERIAL 3 & ANDROID 14/15 HAPTIC CONSTANTS & WAVEFORMS
// ----------------------------------------------------------------------------

/**
 * Android 14/15 `HapticFeedbackConstants` & Pixel LRA calibrated waveforms.
 * For devices with high-end LRAs (Pixel), pulses are razor-sharp (1-6ms).
 * For generic motors (ERM), pulses are elongated (8-25ms) to overcome inertia.
 */
const BASE_PATTERNS = {
    // Ultra-light micro tick (scroll wheels, clock ticks, sliders, global tap) -> 1ms dry
    tick: {
        [DeviceFamily.PIXEL]: [1],
        [DeviceFamily.SAMSUNG]: [1],
        [DeviceFamily.XIAOMI]: [1],
        [DeviceFamily.GENERIC_ANDROID]: [1],
        [DeviceFamily.IOS]: [1]
    },

    // Soft click (virtual keyboard, tab switch, radio button tap) -> 1ms dry
    soft: {
        [DeviceFamily.PIXEL]: [1],
        [DeviceFamily.SAMSUNG]: [1],
        [DeviceFamily.XIAOMI]: [1],
        [DeviceFamily.GENERIC_ANDROID]: [1],
        [DeviceFamily.IOS]: [1]
    },

    // Standard button tap / click -> 1ms dry
    click: {
        [DeviceFamily.PIXEL]: [1],
        [DeviceFamily.SAMSUNG]: [1],
        [DeviceFamily.XIAOMI]: [1],
        [DeviceFamily.GENERIC_ANDROID]: [1],
        [DeviceFamily.IOS]: [1]
    },

    // Standard interactive tap -> 1ms dry
    tap: {
        [DeviceFamily.PIXEL]: [1],
        [DeviceFamily.SAMSUNG]: [1],
        [DeviceFamily.XIAOMI]: [1],
        [DeviceFamily.GENERIC_ANDROID]: [1],
        [DeviceFamily.IOS]: [1]
    },

    // Crisp mechanical press
    rigid: {
        [DeviceFamily.PIXEL]: [2],
        [DeviceFamily.SAMSUNG]: [2],
        [DeviceFamily.XIAOMI]: [2],
        [DeviceFamily.GENERIC_ANDROID]: [2],
        [DeviceFamily.IOS]: [1]
    },

    // Selection change (segmented controls, radio, dropdown option)
    selection: {
        [DeviceFamily.PIXEL]: [1],
        [DeviceFamily.SAMSUNG]: [1],
        [DeviceFamily.XIAOMI]: [1],
        [DeviceFamily.GENERIC_ANDROID]: [1],
        [DeviceFamily.IOS]: [1]
    },

    // Light impact
    light: {
        [DeviceFamily.PIXEL]: [2],
        [DeviceFamily.SAMSUNG]: [2],
        [DeviceFamily.XIAOMI]: [2],
        [DeviceFamily.GENERIC_ANDROID]: [2],
        [DeviceFamily.IOS]: [1]
    },

    // Medium impact
    medium: {
        [DeviceFamily.PIXEL]: [4],
        [DeviceFamily.SAMSUNG]: [4],
        [DeviceFamily.XIAOMI]: [4],
        [DeviceFamily.GENERIC_ANDROID]: [4],
        [DeviceFamily.IOS]: [2]
    },

    // Heavy impact
    heavy: {
        [DeviceFamily.PIXEL]: [6],
        [DeviceFamily.SAMSUNG]: [6],
        [DeviceFamily.XIAOMI]: [6],
        [DeviceFamily.GENERIC_ANDROID]: [6],
        [DeviceFamily.IOS]: [3]
    },

    // Ascending dual-pulse confirmation
    confirm: {
        [DeviceFamily.PIXEL]: [2, 30, 3],
        [DeviceFamily.SAMSUNG]: [2, 30, 3],
        [DeviceFamily.XIAOMI]: [2, 30, 3],
        [DeviceFamily.GENERIC_ANDROID]: [2, 30, 3],
        [DeviceFamily.IOS]: [1, 30, 2]
    },
    success: {
        [DeviceFamily.PIXEL]: [2, 30, 3],
        [DeviceFamily.SAMSUNG]: [2, 30, 3],
        [DeviceFamily.XIAOMI]: [2, 30, 3],
        [DeviceFamily.GENERIC_ANDROID]: [2, 30, 3],
        [DeviceFamily.IOS]: [1, 30, 2]
    },

    // Alert / Warning pulse
    warning: {
        [DeviceFamily.PIXEL]: [3, 40, 3],
        [DeviceFamily.SAMSUNG]: [3, 40, 3],
        [DeviceFamily.XIAOMI]: [3, 40, 3],
        [DeviceFamily.GENERIC_ANDROID]: [3, 40, 3],
        [DeviceFamily.IOS]: [2, 40, 2]
    },

    // Rejection / Error -> "Живое сердцебиение" [2, 60, 4, 180, 2, 60, 4]
    reject: {
        [DeviceFamily.PIXEL]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.SAMSUNG]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.XIAOMI]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.GENERIC_ANDROID]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.IOS]: [2, 60, 4, 180, 2, 60, 4]
    },
    error: {
        [DeviceFamily.PIXEL]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.SAMSUNG]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.XIAOMI]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.GENERIC_ANDROID]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.IOS]: [2, 60, 4, 180, 2, 60, 4]
    },

    // Heartbeat rhythm -> "Живое сердцебиение" [2, 60, 4, 180, 2, 60, 4]
    heartbeat: {
        [DeviceFamily.PIXEL]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.SAMSUNG]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.XIAOMI]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.GENERIC_ANDROID]: [2, 60, 4, 180, 2, 60, 4],
        [DeviceFamily.IOS]: [2, 60, 4, 180, 2, 60, 4]
    },

    // Material Switch / Toggle on
    toggle_on: {
        [DeviceFamily.PIXEL]: [2, 20, 3],
        [DeviceFamily.SAMSUNG]: [2, 20, 3],
        [DeviceFamily.XIAOMI]: [2, 20, 3],
        [DeviceFamily.GENERIC_ANDROID]: [2, 20, 3],
        [DeviceFamily.IOS]: [1, 20, 2]
    },

    // Material Switch / Toggle off
    toggle_off: {
        [DeviceFamily.PIXEL]: [3, 20, 2],
        [DeviceFamily.SAMSUNG]: [3, 20, 2],
        [DeviceFamily.XIAOMI]: [3, 20, 2],
        [DeviceFamily.GENERIC_ANDROID]: [3, 20, 2],
        [DeviceFamily.IOS]: [2, 20, 1]
    },

    // Long press acknowledgement
    longpress: {
        [DeviceFamily.PIXEL]: [4, 15, 3],
        [DeviceFamily.SAMSUNG]: [4, 15, 3],
        [DeviceFamily.XIAOMI]: [4, 15, 3],
        [DeviceFamily.GENERIC_ANDROID]: [4, 15, 3],
        [DeviceFamily.IOS]: [3, 15, 2]
    },

    // Gesture drag start
    gesture_start: {
        [DeviceFamily.PIXEL]: [1],
        [DeviceFamily.SAMSUNG]: [1],
        [DeviceFamily.XIAOMI]: [1],
        [DeviceFamily.GENERIC_ANDROID]: [1],
        [DeviceFamily.IOS]: [1]
    },

    // Gesture drop / release
    gesture_end: {
        [DeviceFamily.PIXEL]: [2],
        [DeviceFamily.SAMSUNG]: [2],
        [DeviceFamily.XIAOMI]: [2],
        [DeviceFamily.GENERIC_ANDROID]: [2],
        [DeviceFamily.IOS]: [1]
    },

    // Quick double tap
    double_tap: {
        [DeviceFamily.PIXEL]: [1, 25, 1],
        [DeviceFamily.SAMSUNG]: [1, 25, 1],
        [DeviceFamily.XIAOMI]: [1, 25, 1],
        [DeviceFamily.GENERIC_ANDROID]: [1, 25, 1],
        [DeviceFamily.IOS]: [1, 25, 1]
    },

    // Overscroll edge bounce (rubber banding)
    bounce: {
        [DeviceFamily.PIXEL]: [2, 16, 1],
        [DeviceFamily.SAMSUNG]: [2, 16, 1],
        [DeviceFamily.XIAOMI]: [2, 16, 1],
        [DeviceFamily.GENERIC_ANDROID]: [2, 16, 1],
        [DeviceFamily.IOS]: [1, 16, 1]
    },

    // Pop / Bubble bursting
    pop: {
        [DeviceFamily.PIXEL]: [2, 12, 1],
        [DeviceFamily.SAMSUNG]: [2, 12, 1],
        [DeviceFamily.XIAOMI]: [2, 12, 1],
        [DeviceFamily.GENERIC_ANDROID]: [2, 12, 1],
        [DeviceFamily.IOS]: [1, 12, 1]
    },

    // Keyboard keystroke
    keyboard: {
        [DeviceFamily.PIXEL]: [1],
        [DeviceFamily.SAMSUNG]: [1],
        [DeviceFamily.XIAOMI]: [1],
        [DeviceFamily.GENERIC_ANDROID]: [1],
        [DeviceFamily.IOS]: [1]
    },

    // Subtle nudge / notification
    nudge: {
        [DeviceFamily.PIXEL]: [2, 20, 2],
        [DeviceFamily.SAMSUNG]: [2, 20, 2],
        [DeviceFamily.XIAOMI]: [2, 20, 2],
        [DeviceFamily.GENERIC_ANDROID]: [2, 20, 2],
        [DeviceFamily.IOS]: [1, 20, 1]
    }
}

export { BASE_PATTERNS }
