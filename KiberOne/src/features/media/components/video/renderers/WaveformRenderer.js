import { clampNumber, clampUnit } from '@/shared/lib/math/number.js'

function drawWaveLine(ctx, { x, top = 2, bottom, color, lineWidth = 1 }) {
    ctx.strokeStyle = color
    ctx.lineWidth = lineWidth
    ctx.beginPath()
    ctx.moveTo(x + 0.5, top)
    ctx.lineTo(x + 0.5, bottom)
    ctx.stroke()
}

export function drawWaveformTimeline(payload) {
    const {
        ctx,
        width,
        height,
        ratio,
        isHoverActive,
        localHoverRatio,
        palette,
        peaks,
        minVisualBars = 180,
        maxVisualBars = 820,
        samplePeaksFn
    } = payload

    const bgGradient = ctx.createLinearGradient(0, 0, width, height)
    bgGradient.addColorStop(0, palette.bgStart)
    bgGradient.addColorStop(1, palette.bgEnd)
    ctx.clearRect(0, 0, width, height)
    ctx.fillStyle = bgGradient
    ctx.fillRect(0, 0, width, height)

    const centerY = Math.floor(height / 2)
    ctx.strokeStyle = palette.centerLine
    ctx.lineWidth = 1
    ctx.beginPath()
    ctx.moveTo(0, centerY + 0.5)
    ctx.lineTo(width, centerY + 0.5)
    ctx.stroke()

    const visualBars = clampNumber(
        Math.floor(width / 1.5),
        Math.max(1, Math.floor(Number(minVisualBars))),
        Math.max(1, Math.floor(Number(maxVisualBars)))
    )

    const sampledPeaks = typeof samplePeaksFn === 'function' ? samplePeaksFn(peaks, visualBars) : []

    if (!sampledPeaks.length) {
        if (isHoverActive) {
            const hoverX = clampNumber(clampUnit(Number(localHoverRatio || 0)) * width, 0, width)
            drawWaveLine(ctx, { x: hoverX, bottom: height - 2, color: palette.hoverLine })
        }

        const playheadX = clampNumber(width * ratio, 0, width)
        drawWaveLine(ctx, { x: playheadX, top: 3, bottom: height - 3, color: palette.playhead })

        return
    }

    const count = sampledPeaks.length
    const gap = width >= 680 ? 1.2 : 1
    const barWidth = Math.max(1, (width - (count - 1) * gap) / count)
    const progressFillWidth = width * ratio

    ctx.fillStyle = palette.progressFill
    ctx.fillRect(0, 0, progressFillWidth, height)

    for (let i = 0; i < count; i += 1) {
        const x = i * (barWidth + gap)
        const value = Math.max(0.02, Math.min(1, Number(sampledPeaks[i] || 0)))
        const amplitude = Math.max(1.5, ((height - 12) * value) / 2)
        const y = centerY - amplitude
        const h = amplitude * 2
        const barCenter = x + barWidth / 2
        const isPlayed = barCenter <= progressFillWidth
        const glowZone = Math.abs(barCenter - progressFillWidth) <= 3

        if (glowZone) ctx.fillStyle = palette.barGlow
        else if (isPlayed) ctx.fillStyle = palette.barPlayed
        else ctx.fillStyle = palette.barUnplayed

        ctx.fillRect(x, y, Math.max(1, barWidth), h)
    }

    if (isHoverActive) {
        const hoverX = clampNumber(clampUnit(Number(localHoverRatio || 0)) * width, 0, width)
        drawWaveLine(ctx, { x: hoverX, bottom: height - 2, color: palette.hoverLine })
    }

    const playheadX = clampNumber(progressFillWidth, 0, width)
    drawWaveLine(ctx, { x: playheadX, top: 3, bottom: height - 3, color: palette.playhead })
}
