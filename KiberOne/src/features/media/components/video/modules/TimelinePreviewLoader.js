import { clampNumber } from '@/shared/lib/math/number.js'

const DEFAULT_WIDTH = 132
const DEFAULT_HEIGHT = 75
const DEFAULT_CACHE_LIMIT = 72
const DEFAULT_SEEK_DELAY_MS = 84
const DEFAULT_FRAME_STEP_SEC = 0.2
const DEFAULT_ENCODE_QUALITY = 0.56
const MIN_FRAME_STEP_SEC = 0.04

function quantizeSeconds(seconds, frameStepSec) {
    const step = Math.max(MIN_FRAME_STEP_SEC, Number(frameStepSec || DEFAULT_FRAME_STEP_SEC))
    const raw = Number(seconds || 0)
    if (!Number.isFinite(raw) || raw <= 0) return 0
    return Math.max(0, Math.round(raw / step) * step)
}

function toCacheKey(seconds, frameStepSec) {
    return quantizeSeconds(seconds, frameStepSec).toFixed(3)
}

function canvasToObjectUrl(canvas, quality = DEFAULT_ENCODE_QUALITY) {
    return new Promise((resolve) => {
        if (!(canvas instanceof HTMLCanvasElement) || typeof canvas.toBlob !== 'function') {
            resolve('')
            return
        }
        try {
            canvas.toBlob(
                (blob) => {
                    if (!(blob instanceof Blob)) {
                        resolve('')
                        return
                    }
                    resolve(URL.createObjectURL(blob))
                },
                'image/jpeg',
                clampNumber(Number(quality || DEFAULT_ENCODE_QUALITY), 0.2, 0.95)
            )
        } catch {
            resolve('')
        }
    })
}

export function createTimelinePreviewLoader({
    width = DEFAULT_WIDTH,
    height = DEFAULT_HEIGHT,
    cacheLimit = DEFAULT_CACHE_LIMIT,
    seekDelayMs = DEFAULT_SEEK_DELAY_MS,
    frameStepSec = DEFAULT_FRAME_STEP_SEC,
    quality = DEFAULT_ENCODE_QUALITY
} = {}) {
    const listeners = new Set()
    const frameCache = new Map()
    const frameEncodeQuality = clampNumber(Number(quality || DEFAULT_ENCODE_QUALITY), 0.2, 0.9)

    let disposed = false
    let sourceUrl = ''
    let previewVideo = null
    let previewCanvas = null
    let metadataReady = false
    let seekInFlight = false
    let pendingSec = null
    let seekTimerId = 0

    let onLoadedMetadata = null
    let onSeeked = null
    let onError = null

    const state = {
        status: 'idle',
        url: '',
        seconds: 0,
        error: ''
    }

    function notify() {
        const snapshot = {
            status: state.status,
            url: state.url,
            seconds: state.seconds,
            error: state.error
        }
        for (const listener of listeners) {
            try {
                listener(snapshot)
            } catch {
                // Ignore subscriber errors.
            }
        }
    }

    function setState(next) {
        if (disposed || !next || typeof next !== 'object') return
        let changed = false
        for (const [key, value] of Object.entries(next)) {
            if (!(key in state)) continue
            if (state[key] === value) continue
            state[key] = value
            changed = true
        }
        if (changed) notify()
    }

    function revokeCacheEntry(url) {
        if (!url) return
        try {
            URL.revokeObjectURL(url)
        } catch {
            // Ignore.
        }
    }

    function clearCache() {
        for (const entry of frameCache.values()) {
            revokeCacheEntry(entry?.url)
        }
        frameCache.clear()
    }

    function clearSeekTimer() {
        if (!seekTimerId) return
        clearTimeout(seekTimerId)
        seekTimerId = 0
    }

    function detachPreviewVideo() {
        clearSeekTimer()
        seekInFlight = false
        metadataReady = false
        pendingSec = null
        if (!(previewVideo instanceof HTMLVideoElement)) {
            previewVideo = null
            return
        }
        if (onLoadedMetadata) {
            previewVideo.removeEventListener('loadedmetadata', onLoadedMetadata)
        }
        if (onSeeked) {
            previewVideo.removeEventListener('seeked', onSeeked)
        }
        if (onError) {
            previewVideo.removeEventListener('error', onError)
        }
        onLoadedMetadata = null
        onSeeked = null
        onError = null
        previewVideo.pause?.()
        previewVideo.removeAttribute('src')
        previewVideo.load?.()
        previewVideo = null
    }

    function promoteCacheEntry(cacheKey) {
        const cached = frameCache.get(cacheKey)
        if (!cached) return null
        frameCache.delete(cacheKey)
        frameCache.set(cacheKey, cached)
        return cached
    }

    function trimCache() {
        const safeLimit = Math.max(12, Number(cacheLimit || DEFAULT_CACHE_LIMIT))
        while (frameCache.size > safeLimit) {
            const oldestKey = frameCache.keys().next().value
            if (!oldestKey) break
            const oldest = frameCache.get(oldestKey)
            frameCache.delete(oldestKey)
            revokeCacheEntry(oldest?.url)
        }
    }

    function getClampedSeconds(seconds) {
        if (!(previewVideo instanceof HTMLVideoElement)) return Math.max(0, Number(seconds || 0))
        const duration = Number(previewVideo.duration || 0)
        const raw = Math.max(0, Number(seconds || 0))
        if (!Number.isFinite(duration) || duration <= 0) return raw
        return clampNumber(raw, 0, duration)
    }

    function ensureCanvas() {
        if (!(previewCanvas instanceof HTMLCanvasElement)) {
            previewCanvas = document.createElement('canvas')
        }
        previewCanvas.width = Math.max(48, Number(width || DEFAULT_WIDTH))
        previewCanvas.height = Math.max(30, Number(height || DEFAULT_HEIGHT))
        return previewCanvas
    }

    async function captureFrame(seconds) {
        if (disposed || !(previewVideo instanceof HTMLVideoElement)) return
        const video = previewVideo
        if (!video.videoWidth || !video.videoHeight) {
            setState({ status: 'loading' })
            return
        }

        const canvas = ensureCanvas()
        const ctx = canvas.getContext('2d')
        if (!ctx) {
            setState({ status: 'error', error: 'canvas_context_unavailable' })
            return
        }

        const canvasWidth = canvas.width
        const canvasHeight = canvas.height
        // Use "cover" fit so vertical videos are still readable in thumbnail previews.
        const scale = Math.max(canvasWidth / video.videoWidth, canvasHeight / video.videoHeight)
        const drawWidth = Math.max(1, Math.round(video.videoWidth * scale))
        const drawHeight = Math.max(1, Math.round(video.videoHeight * scale))
        const drawX = Math.round((canvasWidth - drawWidth) / 2)
        const drawY = Math.round((canvasHeight - drawHeight) / 2)

        ctx.clearRect(0, 0, canvasWidth, canvasHeight)
        ctx.fillStyle = 'rgba(0,0,0,0.78)'
        ctx.fillRect(0, 0, canvasWidth, canvasHeight)
        try {
            ctx.drawImage(video, drawX, drawY, drawWidth, drawHeight)
        } catch {
            setState({ status: 'error', error: 'draw_image_failed' })
            return
        }

        const cacheKey = toCacheKey(seconds, frameStepSec)
        const objectUrl = await canvasToObjectUrl(canvas, frameEncodeQuality)
        if (disposed || !objectUrl) {
            setState({ status: 'error', error: 'encode_frame_failed' })
            return
        }

        const existing = frameCache.get(cacheKey)
        if (existing?.url) revokeCacheEntry(existing.url)
        frameCache.set(cacheKey, {
            url: objectUrl,
            seconds: quantizeSeconds(seconds, frameStepSec)
        })
        trimCache()

        setState({
            status: 'ready',
            url: objectUrl,
            seconds: quantizeSeconds(seconds, frameStepSec),
            error: ''
        })
    }

    function queueSeek({ immediate = false } = {}) {
        if (disposed) return
        if (!(previewVideo instanceof HTMLVideoElement)) return
        if (!metadataReady || seekInFlight || pendingSec === null) return
        if (seekTimerId && !immediate) return
        if (seekTimerId && immediate) clearSeekTimer()

        seekTimerId = setTimeout(
            async () => {
                seekTimerId = 0
                if (disposed || !(previewVideo instanceof HTMLVideoElement)) return
                if (!metadataReady || seekInFlight || pendingSec === null) return

                const nextSec = pendingSec
                pendingSec = null
                const safeSec = getClampedSeconds(nextSec)
                if (Math.abs(Number(previewVideo.currentTime || 0) - safeSec) < 0.05) {
                    await captureFrame(safeSec)
                    queueSeek({ immediate: true })
                    return
                }

                try {
                    seekInFlight = true
                    previewVideo.currentTime = safeSec
                } catch {
                    seekInFlight = false
                    pendingSec = safeSec
                    setState({ status: 'error', error: 'seek_failed' })
                }
            },
            immediate ? 0 : Math.max(0, Number(seekDelayMs || DEFAULT_SEEK_DELAY_MS))
        )
    }

    function createPreviewVideo(source) {
        if (typeof document === 'undefined') return null
        const normalized = String(source || '').trim()
        if (!normalized) return null

        const video = document.createElement('video')
        video.preload = 'auto'
        video.muted = true
        video.playsInline = true
        if (/^https?:\/\//i.test(normalized)) {
            video.crossOrigin = 'use-credentials'
        }

        onLoadedMetadata = () => {
            metadataReady = true
            if (pendingSec !== null) queueSeek({ immediate: true })
        }
        onSeeked = async () => {
            seekInFlight = false
            const safeSec = getClampedSeconds(previewVideo?.currentTime ?? 0)
            await captureFrame(safeSec)
            queueSeek({ immediate: true })
        }
        onError = () => {
            seekInFlight = false
            metadataReady = false
            setState({ status: 'error', error: 'video_error' })
        }

        video.addEventListener('loadedmetadata', onLoadedMetadata)
        video.addEventListener('seeked', onSeeked)
        video.addEventListener('error', onError)
        video.src = normalized
        metadataReady = video.readyState >= 1
        return video
    }

    function setSource(nextSource) {
        const normalized = String(nextSource || '').trim()
        if (disposed) return
        if (normalized === sourceUrl && previewVideo) return

        sourceUrl = normalized
        detachPreviewVideo()
        clearCache()
        setState({
            status: 'idle',
            url: '',
            seconds: 0,
            error: ''
        })
        if (!sourceUrl) return
        previewVideo = createPreviewVideo(sourceUrl)
    }

    function requestFrame(seconds, { immediate = false } = {}) {
        if (disposed || !sourceUrl) return
        if (!(previewVideo instanceof HTMLVideoElement)) {
            setState({ status: 'error', error: 'video_not_ready' })
            return
        }

        const safeSec = getClampedSeconds(seconds)
        const cacheKey = toCacheKey(safeSec, frameStepSec)
        const cached = promoteCacheEntry(cacheKey)
        if (cached?.url) {
            setState({
                status: 'ready',
                url: cached.url,
                seconds: cached.seconds,
                error: ''
            })
            return
        }

        const quantizedSec = quantizeSeconds(safeSec, frameStepSec)
        if (
            pendingSec !== null &&
            Math.abs(Number(pendingSec || 0) - quantizedSec) < 0.0005 &&
            (seekInFlight || Boolean(seekTimerId))
        ) {
            return
        }

        pendingSec = quantizedSec
        setState({
            status: 'loading',
            seconds: pendingSec,
            error: ''
        })
        queueSeek({ immediate })
    }

    function subscribe(listener) {
        if (typeof listener !== 'function') return () => { }
        listeners.add(listener)
        listener({
            status: state.status,
            url: state.url,
            seconds: state.seconds,
            error: state.error
        })
        return () => {
            listeners.delete(listener)
        }
    }

    function dispose() {
        if (disposed) return
        disposed = true
        clearSeekTimer()
        detachPreviewVideo()
        clearCache()
        listeners.clear()
    }

    return {
        setSource,
        requestFrame,
        subscribe,
        dispose
    }
}
