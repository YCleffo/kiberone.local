const getFileName = (fileOrName) => {
    if (!fileOrName) return ''
    if (typeof fileOrName === 'string') return fileOrName
    return fileOrName.name || ''
}

const FILE_EXTENSION_ICON_MAP = Object.freeze({
    doc: 'doc',
    docx: 'docx',
    xls: 'xsl',
    xlsx: 'xsl',
    csv: 'csv',
    ppt: 'ppt',
    pptx: 'ppt',
    pdf: 'pdf',
    png: 'png',
    jpg: 'jpeg',
    jpeg: 'jpeg',
    gif: 'gif',
    bmp: 'bmp',
    svg: 'svg',
    ai: 'ai',
    psd: 'psd',
    txt: 'txt',
    rtf: 'txt',
    zip: 'zip',
    rar: 'rar',
    '7z': 'zip',
    tar: 'zip',
    gz: 'zip',
    mp3: 'mp3',
    wav: 'wav',
    wma: 'wma',
    ogg: 'mp3',
    mp4: 'mp4',
    avi: 'avi',
    mov: 'mov',
    flv: 'flv',
    mpeg: 'mpeg',
    html: 'html',
    xml: 'xml',
    exe: 'exe',
    dll: 'dll',
    iso: 'iso'
})

const ensureLeadingSlash = (value) => {
    if (!value) return '/'
    return value.startsWith('/') ? value : `/${value}`
}

const toProxyUploadsPath = (pathname) => {
    const normalizedPath = ensureLeadingSlash(String(pathname || '').replace(/\\/g, '/'))
    if (!normalizedPath.includes('/uploads/')) return normalizedPath
    return normalizedPath.replace(/^.*\/uploads\//, '/uploads/')
}

const parseUrlSafe = (url) => {
    try {
        const base = typeof window !== 'undefined' ? window.location.origin : 'http://localhost'
        return new URL(String(url || ''), base)
    } catch {
        return null
    }
}

export const decodeFileName = (value) => {
    try {
        return decodeURIComponent(String(value || '').replace(/\+/g, ' '))
    } catch {
        return String(value || '')
    }
}

export const getMediaFileName = (url) => {
    if (!url || url === 'none') return ''
    const parsed = parseUrlSafe(url)
    if (parsed) {
        const queryName = parsed.searchParams.get('name')
        if (queryName) return decodeFileName(queryName)
        return decodeFileName(parsed.pathname.split('/').pop() || '')
    }
    const [pathOnly] = String(url).split('?')
    return decodeFileName(pathOnly.split('/').pop() || '')
}

export const normalizeMediaUrl = (url) => {
    if (!url || url === 'none') return ''
    const raw = String(url).trim()
    const parsed = parseUrlSafe(raw)

    if (!parsed) {
        if (typeof window !== 'undefined' && raw.startsWith('/')) {
            if (raw.includes('/uploads/')) {
                return `${window.location.origin}${toProxyUploadsPath(raw)}`
            }
            return `${window.location.origin}${ensureLeadingSlash(raw)}`
        }
        if (
            typeof window !== 'undefined' &&
            window.location.protocol === 'https:' &&
            raw.startsWith('http://')
        ) {
            return `https://${raw.slice('http://'.length)}`
        }
        return raw
    }

    if (typeof window !== 'undefined') {
        const hasUploads = parsed.pathname.includes('/uploads/')
        if (hasUploads) {
            return `${window.location.origin}${toProxyUploadsPath(parsed.pathname)}${parsed.search}`
        }

        if (window.location.protocol === 'https:' && parsed.protocol === 'http:') {
            parsed.protocol = 'https:'
        }
    }

    return parsed.toString()
}

export const getFileExtension = (fileOrName) => {
    const name = getFileName(fileOrName)
    if (!name) return ''
    const cleanName = String(name).split('?')[0].split('#')[0]
    const lastSegment = cleanName.split(/[\\/]/).pop() || ''
    const dotIndex = lastSegment.lastIndexOf('.')
    if (dotIndex === -1 || dotIndex === lastSegment.length - 1) return ''
    return lastSegment.slice(dotIndex + 1).toLowerCase()
}

export const getFileNameParts = (fullName) => {
    if (!fullName) return { base: '', ext: '' }
    const name = String(fullName)
    const dotIndex = name.lastIndexOf('.')
    if (dotIndex === -1) return { base: name, ext: '' }
    return {
        base: name.substring(0, dotIndex),
        ext: name.substring(dotIndex)
    }
}

export const formatFileSize = (bytes = 0) => {
    const value = Number(bytes || 0)
    if (!Number.isFinite(value) || value <= 0) return '0 Б'
    if (value < 1024) return `${value} Б`
    if (value < 1024 * 1024) return `${Math.round(value / 1024)} КБ`
    if (value < 1024 * 1024 * 1024) return `${(value / 1024 / 1024).toFixed(1)} МБ`
    return `${(value / 1024 / 1024 / 1024).toFixed(2)} ГБ`
}

export const getFileExtensionIconName = (ext) => {
    const normalizedExt = String(ext || '')
        .replace(/^\./, '')
        .toLowerCase()
    return FILE_EXTENSION_ICON_MAP[normalizedExt] || 'txt'
}

export const getIconByExtension = (ext) => `file-${getFileExtensionIconName(ext)}`

export const getFileIconName = (fileOrName) => getIconByExtension(getFileExtension(fileOrName))
