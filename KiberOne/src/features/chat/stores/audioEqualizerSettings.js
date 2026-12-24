const EQ_BAND_FREQUENCIES = Object.freeze([
    31, 43, 63, 87, 125, 175, 250, 350, 500, 700, 1000, 1400, 2000, 2800, 4000, 5600, 8000, 11200,
    16000, 22000
])

const EQ_BAND_MIN_DB = -15
const EQ_BAND_MAX_DB = 15
const EQ_PREAMP_MIN_DB = -25
const EQ_PREAMP_MAX_DB = 20
const EQ_NORMALIZATION_TARGET_MIN_DEFAULT = -9
const EQ_NORMALIZATION_TARGET_MAX_DEFAULT = 0
const EQ_PREAMP_SAFETY_RATIO = 0.58
const EQ_PREAMP_SAFETY_MAX_CUT_DB = 12
const EQ_NORMALIZATION_MIN_DB = -25
const EQ_NORMALIZATION_MAX_DB = 0

const AUDIO_EFFECT_PARAMETERS = Object.freeze({
    eqPreampDb: { min: EQ_PREAMP_MIN_DB, max: EQ_PREAMP_MAX_DB, step: 0.1, default: 0 },
    playbackRate: { min: 0.5, max: 2, step: 0.01, default: 1 },
    pitchSemitone: { min: -12, max: 12, step: 0.1, default: 0 },
    reverbDryWet: { min: 0, max: 1, step: 0.01, default: 0.15 },
    reverbDecay: { min: 0.1, max: 10, step: 0.1, default: 2 },
    reverbPreDelay: { min: 0, max: 100, step: 1, default: 20 },
    eqNormalizationTargetMinDb: { min: EQ_NORMALIZATION_MIN_DB, max: EQ_NORMALIZATION_MAX_DB, step: 0.1, default: EQ_NORMALIZATION_TARGET_MIN_DEFAULT },
    eqNormalizationTargetMaxDb: { min: EQ_NORMALIZATION_MIN_DB, max: EQ_NORMALIZATION_MAX_DB, step: 0.1, default: EQ_NORMALIZATION_TARGET_MAX_DEFAULT }
})

const clamp = (value, min, max) => {
    const numeric = Number(value)
    if (!Number.isFinite(numeric)) return min
    return Math.max(min, Math.min(max, numeric))
}

const normalizeEffectValue = (key, value) => {
    const parameter = AUDIO_EFFECT_PARAMETERS[key]
    return clamp(value ?? parameter.default, parameter.min, parameter.max)
}

const normalizeEqBandGain = (value) => clamp(value, EQ_BAND_MIN_DB, EQ_BAND_MAX_DB)

const normalizeEqBandGains = (values) => {
    const source = Array.isArray(values) ? values : []
    return EQ_BAND_FREQUENCIES.map((_, index) => normalizeEqBandGain(source[index] || 0))
}

const normalizeEqPreampDb = (value) => {
    const numeric = Number(value)
    if (!Number.isFinite(numeric)) return 0
    return clamp(numeric, EQ_PREAMP_MIN_DB, EQ_PREAMP_MAX_DB)
}

const COMPRESSOR_PARAMETERS = Object.freeze({
    threshold: { min: -100, max: 0, step: 1, default: -24 },
    knee: { min: 0, max: 40, step: 1, default: 30 },
    ratio: { min: 1, max: 20, step: 0.1, default: 12 },
    attack: { min: 0, max: 1000, step: 1, default: 3 },
    release: { min: 0, max: 1000, step: 1, default: 250 }
})

const normalizeCompressorSettings = (settings) => Object.fromEntries(
    Object.entries(COMPRESSOR_PARAMETERS).map(([key, parameter]) => [
        key, clamp(settings?.[key] ?? parameter.default, parameter.min, parameter.max)
    ])
)

const parseObjectSafe = (value) => {
    if (!value) return null
    if (typeof value === 'object') return value
    if (typeof value !== 'string') return null
    try {
        const parsed = JSON.parse(value)
        return parsed && typeof parsed === 'object' ? parsed : null
    } catch {
        return null
    }
}

export {
    EQ_BAND_FREQUENCIES,
    EQ_PREAMP_MIN_DB,
    EQ_NORMALIZATION_TARGET_MIN_DEFAULT,
    EQ_NORMALIZATION_TARGET_MAX_DEFAULT,
    EQ_PREAMP_SAFETY_RATIO,
    EQ_PREAMP_SAFETY_MAX_CUT_DB,
    EQ_NORMALIZATION_MIN_DB,
    EQ_NORMALIZATION_MAX_DB,
    clamp,
    normalizeEqBandGain,
    normalizeEqBandGains,
    normalizeEqPreampDb,
    parseObjectSafe,
    EQ_BAND_MIN_DB,
    EQ_BAND_MAX_DB,
    EQ_PREAMP_MAX_DB,
    AUDIO_EFFECT_PARAMETERS,
    normalizeEffectValue,
    COMPRESSOR_PARAMETERS,
    normalizeCompressorSettings
}
