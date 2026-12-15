import { clampUnit } from '@/shared/lib/math/number.js'
import {
    normalizeUnitArray,
    interpolateArray,
    peakSampleArray
} from '@/shared/ui/controls/lib/canvasSlider.js'

export async function decodePeaksFromSource(url, signal) {
    const resp = await fetch(url, { signal })
    if (!resp.ok) throw new Error('Не удалось получить данные по сети.')
    const buffer = await resp.arrayBuffer()
    const AudioCtx = window.AudioContext || window.webkitAudioContext
    if (!AudioCtx) throw new Error('AudioContext не поддерживается.')
    const ctx = new AudioCtx()
    try {
        const decoded = await ctx.decodeAudioData(buffer)
        return extractPeaksFromAudioBuffer(decoded, 1200)
    } finally {
        ctx.close()
    }
}

export function extractPeaksFromAudioBuffer(buffer, targetCount) {
    const channels = []
    for (let i = 0; i < buffer.numberOfChannels; i++) channels.push(buffer.getChannelData(i))
    const samplesPerBar = Math.floor(buffer.length / targetCount)
    const peaks = []
    for (let i = 0; i < targetCount; i++) {
        let peak = 0
        for (let j = i * samplesPerBar; j < (i + 1) * samplesPerBar; j++) {
            let mixed = 0
            for (let c = 0; c < channels.length; c++) mixed += Math.abs(channels[c][j])
            mixed /= channels.length
            if (mixed > peak) peak = mixed
        }
        peaks.push(clampUnit(peak))
    }
    return peaks
}

export function samplePeaksForBars(peaks, barsCount) {
    const source = normalizeUnitArray(peaks)
    if (!source.length) return []
    if (source.length === barsCount) return source.slice()
    return source.length < barsCount
        ? interpolateArray(source, barsCount, { clampToUnit: true })
        : peakSampleArray(source, barsCount, { clampToUnit: true })
}
