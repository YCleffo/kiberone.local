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
const EQ_PRESET_LIMIT = 48
const EQ_PREAMP_SAFETY_RATIO = 0.58
const EQ_PREAMP_SAFETY_MAX_CUT_DB = 12
const EQ_NORMALIZATION_MIN_DB = EQ_NORMALIZATION_TARGET_MIN_DEFAULT
const EQ_NORMALIZATION_MAX_DB = EQ_NORMALIZATION_TARGET_MAX_DEFAULT

const SYSTEM_PRESETS = Object.freeze([
    {
        id: 'system-flat',
        name: 'Без изменений',
        bands: Array.from({ length: EQ_BAND_FREQUENCIES.length }, () => 0)
    },
    {
        id: 'system-bass',
        name: 'Басы +',
        bands: [7, 6, 5, 4, 3, 2, 1, 0, -1, -2, -2, -2, -3, -3, -4, -4, -4, -4, -5, -5]
    },
    {
        id: 'system-treble',
        name: 'Верхи +',
        bands: [-5, -5, -4, -4, -3, -3, -2, -2, -1, 0, 1, 2, 3, 4, 5, 6, 7, 7, 8, 8]
    },
    {
        id: 'system-vocal',
        name: 'Вокал',
        bands: [-3, -3, -2, -1, 0, 1, 2, 3, 4, 4, 3, 2, 1, 0, -1, -2, -2, -3, -3, -3]
    },
    {
        id: 'system-rock',
        name: 'Рок',
        bands: [5, 4, 3, 2, 1, 0, -1, -1, 0, 1, 2, 3, 4, 5, 5, 4, 3, 2, 1, 0]
    },
    {
        id: 'system-electro',
        name: 'Электро',
        bands: [6, 5, 4, 2, 1, 0, -1, -1, 0, 2, 3, 4, 5, 4, 3, 2, 1, 1, 2, 3]
    },
    {
        id: 'system-classical',
        name: 'Классика',
        bands: [0, 0, 0, 0, 0, 0, 1, 1, 2, 2, 1, 1, 2, 3, 3, 2, 1, 0, 0, 0]
    },
    {
        id: 'system-voice',
        name: 'Речь',
        bands: [-6, -5, -4, -3, -2, -1, 0, 2, 4, 5, 5, 4, 3, 2, 1, 0, -1, -2, -3, -4]
    }
])

const clamp = (value, min, max) => {
    const numeric = Number(value)
    if (!Number.isFinite(numeric)) return min
    return Math.max(min, Math.min(max, numeric))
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

const normalizePresetName = (value, fallback = 'Пресет') => {
    const raw = String(value || '')
        .trim()
        .slice(0, 80)
    if (raw) return raw
    return fallback
}

const normalizePreset = (raw, fallbackId = '') => {
    const source = raw && typeof raw === 'object' ? raw : {}
    const id = String(source.id || fallbackId || '')
        .trim()
        .slice(0, 64)
    const normalizedId = id || `preset-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
    return {
        id: normalizedId,
        name: normalizePresetName(source.name, `Пресет ${normalizedId.slice(-4)}`),
        system: Boolean(source.system),
        bands: normalizeEqBandGains(source.bands || source.bandGains),
        preampDb: normalizeEqPreampDb(source.preampDb),
        eqEnabled: source.eqEnabled === undefined ? true : Boolean(source.eqEnabled),
        eqBandsEnabled: source.eqBandsEnabled === undefined ? true : Boolean(source.eqBandsEnabled),
        eqDynamicsEnabled:
            source.eqDynamicsEnabled === undefined ? true : Boolean(source.eqDynamicsEnabled),
        normalizeEnabled:
            source.normalizeEnabled === undefined ? true : Boolean(source.normalizeEnabled),
        normalizationTargetMinDb: clamp(
            source.normalizationTargetMinDb ?? EQ_NORMALIZATION_TARGET_MIN_DEFAULT,
            EQ_NORMALIZATION_MIN_DB,
            EQ_NORMALIZATION_MAX_DB
        ),
        normalizationTargetMaxDb: clamp(
            source.normalizationTargetMaxDb ?? EQ_NORMALIZATION_TARGET_MAX_DEFAULT,
            EQ_NORMALIZATION_MIN_DB,
            EQ_NORMALIZATION_MAX_DB
        ),
        volume: clamp(source.volume ?? 1, 0, 1),
        reverbEnabled: Boolean(source.reverbEnabled),
        reverbDryWet: clamp(source.reverbDryWet ?? 0.15, 0, 1),
        reverbDecay: clamp(source.reverbDecay ?? 2, 0.1, 10),
        reverbPreDelay: clamp(source.reverbPreDelay ?? 20, 0, 100),
        reverbMode: String(source.reverbMode || 'simple') === 'advanced' ? 'advanced' : 'simple',
        playbackRate: clamp(source.playbackRate ?? 1, 0.5, 2),
        pitchSemitone: clamp(source.pitchSemitone ?? source.playbackPitchSemitone ?? 0, -12, 12),
        loopEnabled: Boolean(source.loopEnabled),
        repeatMode: String(source.repeatMode || (source.loopEnabled ? 'one' : 'none'))
    }
}

const normalizeCustomPresets = (list) => {
    const source = Array.isArray(list) ? list : []
    const out = []
    const seen = new Set(SYSTEM_PRESETS.map((item) => item.id))
    for (let index = 0; index < source.length; index += 1) {
        const next = normalizePreset(source[index], `preset-${index + 1}`)
        if (!next.id || next.system || seen.has(next.id)) continue
        seen.add(next.id)
        out.push({ ...next, system: false })
        if (out.length >= EQ_PRESET_LIMIT) break
    }
    return out
}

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
    SYSTEM_PRESETS,
    clamp,
    normalizeEqBandGain,
    normalizeEqBandGains,
    normalizeEqPreampDb,
    normalizePresetName,
    normalizePreset,
    normalizeCustomPresets,
    parseObjectSafe,
    EQ_BAND_MIN_DB,
    EQ_BAND_MAX_DB,
    EQ_PREAMP_MAX_DB
}
