export function normalizeVideoQuality(value) {
    const normalized = String(value || 'auto').trim().toLowerCase()
    if (normalized === 'source' || normalized === 'original' || normalized === 'full') {
        return 'full'
    }
    if (['1080', '720', '480', '360'].includes(normalized)) return normalized
    return 'auto'
}

export function appendVideoQuality(url, quality) {
    const rawUrl = String(url || '').trim()
    if (!rawUrl) return ''
    const normalizedQuality = normalizeVideoQuality(quality)
    try {
        const parsed = new URL(
            rawUrl,
            typeof window !== 'undefined' ? window.location.origin : 'http://localhost'
        )
        parsed.searchParams.delete('vq')
        parsed.searchParams.delete('video_quality')
        if (normalizedQuality !== 'auto' && normalizedQuality !== 'full') {
            parsed.searchParams.set('vq', normalizedQuality)
        }
        return parsed.toString()
    } catch {
        const [path, hash = ''] = rawUrl.split('#')
        const [basePath, search = ''] = path.split('?')
        const params = new URLSearchParams(search)
        params.delete('vq')
        params.delete('video_quality')
        if (normalizedQuality !== 'auto' && normalizedQuality !== 'full') {
            params.set('vq', normalizedQuality)
        }
        const query = params.toString()
        return `${basePath}${query ? `?${query}` : ''}${hash ? `#${hash}` : ''}`
    }
}
