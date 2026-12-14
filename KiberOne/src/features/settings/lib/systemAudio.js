const SYSTEM_SOUND_STORAGE_KEY = 'isNotificationSoundEnabled'
const NOTIFICATION_SOUND_DEFAULTS_VERSION_KEY = 'notificationSoundDefaultsVersion'
const NOTIFICATION_SOUND_DEFAULTS_VERSION = '2'

let audioUnlockInProgress = false

const getLocalStorage = () => {
    try {
        if (typeof localStorage !== 'undefined') return localStorage
        if (typeof window !== 'undefined') return window.localStorage
    } catch {
        return null
    }

    return null
}

export const migrateNotificationSoundDefaults = () => {
    const storage = getLocalStorage()
    if (!storage) return false

    try {
        if (
            storage.getItem(NOTIFICATION_SOUND_DEFAULTS_VERSION_KEY) ===
            NOTIFICATION_SOUND_DEFAULTS_VERSION
        ) {
            return false
        }

        storage.setItem(SYSTEM_SOUND_STORAGE_KEY, 'false')
        storage.setItem('isHapticAudioEnabled', 'false')
        storage.setItem(
            NOTIFICATION_SOUND_DEFAULTS_VERSION_KEY,
            NOTIFICATION_SOUND_DEFAULTS_VERSION
        )
        return true
    } catch {
        return false
    }
}

const readStoredSoundState = () => {
    if (typeof window === 'undefined' && typeof localStorage === 'undefined') return false

    try {
        migrateNotificationSoundDefaults()
        const storage = getLocalStorage()
        if (!storage) return false
        const saved = storage.getItem(SYSTEM_SOUND_STORAGE_KEY)
        if (saved === null) return false
        return JSON.parse(saved) === true
    } catch {
        return false
    }
}

export const areSystemSoundsEnabled = () => {
    if (typeof window === 'undefined') return false
    if (typeof window._appSystemSoundsEnabled === 'boolean') {
        return window._appSystemSoundsEnabled
    }

    const enabled = readStoredSoundState()
    window._appSystemSoundsEnabled = enabled
    return enabled
}

export const closeAppAudioContext = () => {
    if (typeof window === 'undefined') return

    const ctx = window._appAudioContext
    window._appAudioContext = null

    if (ctx && ctx.state !== 'closed') {
        try {
            ctx.close()
        } catch {
            // empty
        }
    }
}

export const syncSystemSoundsEnabled = (enabled) => {
    if (typeof window === 'undefined') return

    window._appSystemSoundsEnabled = enabled === true
    if (!window._appSystemSoundsEnabled) {
        closeAppAudioContext()
    }
}

const isRealAudioUnlockGesture = (event) => {
    if (!event?.isTrusted) return false
    return ['click', 'pointerdown', 'touchend'].includes(event.type)
}

export const getAppAudioContext = ({ createIfMissing = false } = {}) => {
    if (typeof window === 'undefined' || !areSystemSoundsEnabled()) return null

    const AudioContextClass = window.AudioContext || window.webkitAudioContext
    if (!AudioContextClass) return null

    try {
        if (!window._appAudioContext && createIfMissing) {
            window._appAudioContext = new AudioContextClass()
        }

        return window._appAudioContext || null
    } catch {
        return null
    }
}

export const unlockAppAudioFromGesture = (event) => {
    if (!isRealAudioUnlockGesture(event) || audioUnlockInProgress || !areSystemSoundsEnabled())
        return

    audioUnlockInProgress = true
    try {
        const ctx = getAppAudioContext({ createIfMissing: true })
        if (!ctx) {
            audioUnlockInProgress = false
            return
        }

        if (ctx.state === 'suspended') {
            ctx.resume()
                .catch(() => {})
                .finally(() => {
                    audioUnlockInProgress = false
                })
            return
        }
    } catch {
        // Browser can still block audio in edge gesture cases.
    }

    audioUnlockInProgress = false
}

export const installAudioUnlockListeners = () => {
    if (typeof window === 'undefined') return

    syncSystemSoundsEnabled(readStoredSoundState())

    window.addEventListener('click', unlockAppAudioFromGesture, { passive: true })
    window.addEventListener('pointerdown', unlockAppAudioFromGesture, { passive: true })
    window.addEventListener('touchend', unlockAppAudioFromGesture, { passive: true })
}
