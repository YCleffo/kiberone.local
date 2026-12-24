const CACHE_LIMIT = 64
const CONCURRENCY = 2
const cache = new Map()
const queue = []
let active = 0

const next = () => {
    if (active >= CONCURRENCY || !queue.length) return
    const job = queue.shift()
    if (job.signal.aborted) {
        job.resolve(null)
        next()
        return
    }
    active++
    void decode(job.url, job.signal, job.extractPeaks).then(job.resolve, job.reject).finally(() => {
        active--
        next()
    })
}

const decode = async (url, signal, extractPeaks) => {
    if (cache.has(url)) {
        const waveform = cache.get(url)
        cache.delete(url)
        cache.set(url, waveform)
        return waveform
    }
    const response = await fetch(url, { signal })
    if (!response.ok) throw new Error('waveform request failed')
    const AudioContextClass = window.AudioContext || window.webkitAudioContext
    if (!AudioContextClass || signal.aborted) return null
    const bytes = await response.arrayBuffer()
    if (signal.aborted) return null
    const context = new AudioContextClass()
    try {
        const buffer = await context.decodeAudioData(bytes)
        if (signal.aborted) return null
        const waveform = {
            peaks: extractPeaks(buffer, 240),
            duration: Number.isFinite(buffer.duration) ? buffer.duration : 0
        }
        cache.set(url, waveform)
        if (cache.size > CACHE_LIMIT) cache.delete(cache.keys().next().value)
        return waveform
    } finally {
        await context.close().catch(() => {})
    }
}

export const loadVoiceWaveform = (url, signal, extractPeaks) => new Promise((resolve, reject) => {
    if (!url || signal.aborted) {
        resolve(null)
        return
    }
    const job = { url, signal, extractPeaks, resolve, reject }
    const abort = () => {
        const index = queue.indexOf(job)
        if (index >= 0) {
            queue.splice(index, 1)
            resolve(null)
        }
    }
    signal.addEventListener('abort', abort, { once: true })
    job.resolve = (waveform) => {
        signal.removeEventListener('abort', abort)
        resolve(waveform)
    }
    job.reject = (error) => {
        signal.removeEventListener('abort', abort)
        reject(error)
    }
    queue.push(job)
    next()
})
