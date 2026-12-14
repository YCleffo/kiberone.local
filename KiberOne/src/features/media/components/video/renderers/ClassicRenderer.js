import { drawRoundedRectPath } from '@/shared/ui/controls/lib/canvasSlider.js'
import { clampNumber, clampUnit } from '@/shared/lib/math/number.js'

export function drawClassicTimeline({
    ctx,
    trackRect,
    canvasHeight = 0,
    ratio = 0,
    playedRatio = null,
    bufferedRatio = null,
    isHoverActive = false,
    localHoverRatio = 0,
    isDragging = false,
    interactionScale = 1,
    palette,
    chapterRatios = []
}) {
    const lineHeight = Math.max(4, Math.min(8, trackRect.height * 0.38))
    const lineY = trackRect.y + (trackRect.height - lineHeight) / 2
    const lineRadius = lineHeight / 2
    const seekRatio = clampUnit(Number(ratio || 0))
    const pointerRatio = clampUnit(Number(localHoverRatio || 0))
    const resolvedPlayedRatio = Number.isFinite(Number(playedRatio))
        ? clampUnit(Number(playedRatio))
        : seekRatio
    const resolvedBufferedRatio = Number.isFinite(Number(bufferedRatio))
        ? clampUnit(Number(bufferedRatio))
        : resolvedPlayedRatio
    const effectiveBufferedRatio = Math.max(resolvedPlayedRatio, resolvedBufferedRatio)
    const previewRatio = isDragging || isHoverActive ? pointerRatio : seekRatio
    const thumbRatio = resolvedPlayedRatio
    const thumbAccentActive = Boolean(isHoverActive || isDragging)
    const playedWidth = Math.max(
        0,
        Math.min(trackRect.width, trackRect.width * resolvedPlayedRatio)
    )
    const bufferedWidth = Math.max(
        0,
        Math.min(trackRect.width, trackRect.width * effectiveBufferedRatio)
    )

    drawRoundedRectPath(ctx, trackRect.x, lineY, trackRect.width, lineHeight, lineRadius)
    ctx.fillStyle = palette.unplayed
    ctx.fill()

    if (bufferedWidth > 0.1) {
        drawRoundedRectPath(ctx, trackRect.x, lineY, bufferedWidth, lineHeight, lineRadius)
        const previousAlpha = Number(ctx.globalAlpha || 1)
        ctx.globalAlpha = 0.72
        ctx.fillStyle = palette.buffered || palette.playback || palette.unplayed
        ctx.fill()
        ctx.globalAlpha = previousAlpha
    }

    if (Array.isArray(chapterRatios) && chapterRatios.length) {
        const markerHeight = Math.max(4, Math.min(9, lineHeight * 1.4))
        const markerY = trackRect.y + (trackRect.height - markerHeight) / 2
        const markerHalfWidth = Math.max(0.75, Math.min(1.5, lineHeight * 0.24))
        const previousAlpha = Number(ctx.globalAlpha || 1)
        ctx.globalAlpha = 0.55
        ctx.fillStyle =
            palette.chapterMarker || palette.playbackMarker || palette.trail || palette.hover
        for (let index = 0; index < chapterRatios.length; index += 1) {
            const ratioValue = clampUnit(Number(chapterRatios[index] || 0))
            if (ratioValue <= 0.001 || ratioValue >= 0.999) continue
            const centerX = trackRect.x + trackRect.width * ratioValue
            const markerX = centerX - markerHalfWidth
            drawRoundedRectPath(
                ctx,
                markerX,
                markerY,
                markerHalfWidth * 2,
                markerHeight,
                Math.max(0.6, markerHalfWidth)
            )
            ctx.fill()
        }
        ctx.globalAlpha = previousAlpha
    }

    const previewGapRatio = Math.max(0, previewRatio - resolvedPlayedRatio)
    const hasPreviewTrail = Boolean(isHoverActive) && !isDragging && previewGapRatio > 0.0008
    if (hasPreviewTrail) {
        const previewStartRatio = resolvedPlayedRatio
        const previewStartX = trackRect.x + trackRect.width * previewStartRatio
        const previewWidth = Math.max(
            0,
            Math.min(trackRect.width, trackRect.width * previewGapRatio)
        )
        drawRoundedRectPath(ctx, previewStartX, lineY, previewWidth, lineHeight, lineRadius)
        const previousAlpha = Number(ctx.globalAlpha || 1)
        ctx.globalAlpha = isDragging ? 0.9 : 0.7
        ctx.fillStyle = palette.playback || palette.trail || palette.hover
        ctx.fill()
        ctx.globalAlpha = previousAlpha
    }

    if (playedWidth > 0.1) {
        drawRoundedRectPath(ctx, trackRect.x, lineY, playedWidth, lineHeight, lineRadius)
        ctx.fillStyle = palette.played
        ctx.fill()
    }

    const thumbX = trackRect.x + trackRect.width * thumbRatio
    const thumbY = trackRect.y + trackRect.height / 2
    const baseThumbRadius = Math.max(5, Math.min(8.5, lineHeight * 1.2))
    const pointerBoost = thumbAccentActive ? 1.05 : 1
    const dragScale = clampNumber(Number(interactionScale || 1), 1, 1.22)
    const desiredRadius = baseThumbRadius * pointerBoost * dragScale
    const safeCanvasHeight = Math.max(0, Number(canvasHeight || 0))
    const topMargin = Math.max(1, thumbY - 1)
    const bottomMargin = Math.max(1, safeCanvasHeight - thumbY - 1)
    const maxRadiusByBounds =
        safeCanvasHeight > 0 ? Math.max(3.2, Math.min(topMargin, bottomMargin)) : desiredRadius
    const thumbRadius = Math.max(3.2, Math.min(desiredRadius, maxRadiusByBounds))

    if (hasPreviewTrail) {
        const playbackMarkerX = trackRect.x + trackRect.width * previewRatio
        const playbackMarkerRadius = Math.max(1.4, Math.min(2.8, lineHeight * 0.45))
        ctx.beginPath()
        ctx.arc(playbackMarkerX, thumbY, playbackMarkerRadius, 0, Math.PI * 2)
        ctx.fillStyle = palette.playbackMarker || palette.playback || palette.trail || palette.hover
        ctx.fill()
    }

    ctx.shadowColor = palette.hover
    ctx.shadowBlur = thumbAccentActive ? 12 : 8
    ctx.shadowOffsetX = 0
    ctx.shadowOffsetY = 0
    ctx.beginPath()
    ctx.arc(thumbX, thumbY, thumbRadius, 0, Math.PI * 2)
    ctx.fillStyle = palette.thumb
    ctx.fill()
    ctx.shadowBlur = 0
    ctx.lineWidth = 2
    ctx.strokeStyle = palette.thumbBorder
    ctx.stroke()
}
