export const formatMediaTime = (seconds) => {
    if (!Number.isFinite(seconds) || seconds < 0) return '0:00'
    const total = Math.floor(seconds)
    const mins = Math.floor(total / 60)
    const secs = total % 60
    return `${mins}:${String(secs).padStart(2, '0')}`
}

export const parseMediaTrackName = (fileName, fallbackTitle = 'Аудиотрек') => {
    const baseName = String(fileName || '')
        .trim()
        .replace(/\.[a-z0-9]+$/i, '')
    const separator = ' - '
    if (baseName.includes(separator)) {
        const parts = baseName.split(separator)
        const artist = (parts.shift() || '').trim()
        const title = parts.join(separator).trim()
        if (artist && title) return { artist, title }
    }

    return {
        artist: 'Неизвестный исполнитель',
        title: baseName || fallbackTitle
    }
}
