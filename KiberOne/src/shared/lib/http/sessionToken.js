export const LEGACY_AUTH_LOCAL_STORAGE_KEYS = ['authToken', 'token', 'parentToken']

export const AUTH_SESSION_TOKEN_KEY = 'kiberone:auth:session'
const AUTH_SESSION_TOKEN_TTL_MS = 12 * 60 * 60 * 1000

export const removeLegacyBearerStorage = () => {
    LEGACY_AUTH_LOCAL_STORAGE_KEYS.forEach((key) => localStorage.removeItem(key))
}

export const readTrustedSessionToken = () => {
    try {
        const value = sessionStorage.getItem(AUTH_SESSION_TOKEN_KEY)
        if (!value) return null
        const payload = JSON.parse(value)
        if (
            !payload ||
            typeof payload.token !== 'string' ||
            !payload.token ||
            !(Number(payload.expiresAt) > Date.now())
        ) {
            sessionStorage.removeItem(AUTH_SESSION_TOKEN_KEY)
            return null
        }

        return payload.token
    } catch {
        try {
            sessionStorage.removeItem(AUTH_SESSION_TOKEN_KEY)
        } catch {
            /* Storage may be unavailable. */
        }
        return null
    }
}

export const writeTrustedSessionToken = (tokenData) => {
    removeLegacyBearerStorage()
    sessionStorage.setItem(
        AUTH_SESSION_TOKEN_KEY,
        JSON.stringify({
            token: tokenData,
            savedAt: Date.now(),
            expiresAt: Date.now() + AUTH_SESSION_TOKEN_TTL_MS
        })
    )
}

export const clearTrustedSessionToken = () => {
    sessionStorage.removeItem(AUTH_SESSION_TOKEN_KEY)
    removeLegacyBearerStorage()
}
