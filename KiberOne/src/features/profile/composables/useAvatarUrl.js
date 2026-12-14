import apiConfig from '@/apiConfig'

const FALLBACK_SVG =
    'data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="%23ccc"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>'

const trimTrailingSlash = (value) => String(value || '').replace(/\/+$/, '')

/**
 * Composable for avatar URL resolution and error handling.
 * Single source of truth for building avatar URLs from paths
 * and providing fallback on image load failure.
 */
export function useAvatarUrl() {
    /**
     * Resolve avatar path to full URL.
     * Supports:
     *  - absolute http(s) URLs, blob and data URLs returned as-is
     *  - relative paths with/without leading "/"
     *  - paths with/without "uploads/" prefix
     *
     * Important: do not rewrite /uploads to api.kiberone.local here.
     * If backend/storage sends an absolute URL, keep it unchanged.
     *
     * @param {string} path
     * @returns {string} full URL or empty string
     */
    const getAvatarUrl = (path) => {
        if (!path) return ''

        const raw = String(path).trim()
        if (!raw || raw === 'none') return ''
        if (/^(https?:|blob:|data:)/i.test(raw)) return raw

        const cleanPath = raw.replace(/^\/+/, '')
        const finalPath = cleanPath.startsWith('uploads/') ? cleanPath : `uploads/${cleanPath}`
        const base = trimTrailingSlash(apiConfig.base)

        return base ? `${base}/${finalPath}` : `/${finalPath}`
    }

    /**
     * Error handler for <img> elements.
     * Replaces src with a profile SVG placeholder.
     *
     * @param {Event} event
     */
    const handleAvatarError = (event) => {
        const target = event?.target
        if (!target || target.src === FALLBACK_SVG) return
        target.src = FALLBACK_SVG
    }

    return {
        getAvatarUrl,
        handleAvatarError,
        FALLBACK_SVG
    }
}
