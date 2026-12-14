export function formatDuration(valueSeconds, { allowHours = true } = {}) {
    const total = Math.max(0, Math.floor(Number(valueSeconds || 0)))
    const hours = Math.floor(total / 3600)
    const minutes = Math.floor((total % 3600) / 60)
    const seconds = total % 60
    if (allowHours && hours > 0) {
        return `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`
    }
    const compactMinutes = allowHours ? minutes : Math.floor(total / 60)
    return `${String(compactMinutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`
}

export function formatDurationMs(valueMs, options = {}) {
    return formatDuration(Number(valueMs || 0) / 1000, options)
}

export function fileTitle(item, { fallbackPrefix = 'Элемент', idField = 'id' } = {}) {
    const title = String(item?.title || '').trim()
    if (title) return title
    const originalName = String(item?.originalName || '').trim()
    if (originalName) return originalName
    return `${fallbackPrefix} #${String(item?.[idField] || '').trim() || '?'}`
}
