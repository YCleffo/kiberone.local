import { getMediaOrientation } from '@/shared/media/useFileItems.js'

export function getMessageMediaKey(message) {
    return String(message?.id || message?.created_at || message?.date || '')
}

export function getAttachmentMediaKey(message, index) {
    return `${getMessageMediaKey(message)}:${index}`
}

export function resolveAttachmentOrientation(message, attachment, index, naturalMediaMeta = {}) {
    const measured = naturalMediaMeta[getAttachmentMediaKey(message, index)]
    return (
        measured?.orientation ||
        attachment?.orientation ||
        getMediaOrientation(attachment?.width, attachment?.height)
    )
}

export function calculateSingleVisualBox({
    message,
    attachment,
    index,
    naturalMediaMeta = {},
    viewportWidth = 1280,
    viewportHeight = 820,
    isMobile = false
}) {
    const measured = naturalMediaMeta[getAttachmentMediaKey(message, index)] || {}
    const rawWidth = Number(measured.width || attachment?.width || 0)
    const rawHeight = Number(measured.height || attachment?.height || 0)
    const orientation = resolveAttachmentOrientation(message, attachment, index, naturalMediaMeta)
    const maxWidth = Math.floor(
        Math.min(isMobile ? 360 : 420, viewportWidth * (isMobile ? 0.78 : 0.7))
    )
    const maxHeight = Math.floor(Math.min(isMobile ? 480 : 520, viewportHeight * 0.62))

    if (!rawWidth || !rawHeight) {
        if (orientation === 'portrait') {
            const height = Math.min(isMobile ? 430 : 500, maxHeight)
            return { width: Math.round((height * 3) / 4), height }
        }
        if (orientation === 'landscape') {
            return { width: maxWidth, height: Math.round((maxWidth * 9) / 16) }
        }
        const size = Math.min(isMobile ? 320 : 340, maxWidth, maxHeight)
        return { width: size, height: size }
    }

    let displayWidth = Math.max(1, rawWidth)
    let displayHeight = Math.max(1, rawHeight)
    const fitScale = Math.min(maxWidth / displayWidth, maxHeight / displayHeight)
    displayWidth *= fitScale
    displayHeight *= fitScale

    const minLongSide = isMobile ? 190 : 220
    const currentLongSide = Math.max(displayWidth, displayHeight)
    if (currentLongSide > 0 && currentLongSide < minLongSide) {
        const growScale = minLongSide / currentLongSide
        displayWidth *= growScale
        displayHeight *= growScale
        const clampScale = Math.min(1, maxWidth / displayWidth, maxHeight / displayHeight)
        displayWidth *= clampScale
        displayHeight *= clampScale
    }

    return {
        width: Math.max(1, Math.round(displayWidth)),
        height: Math.max(1, Math.round(displayHeight))
    }
}
