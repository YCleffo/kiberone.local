import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { normalizeMediaUrl } from '@/shared/media/fileHelpers.js'
import { useUserStore } from '@/features/student/stores/userStore.js'

const LOCAL_EQ_SETTINGS_KEY = 'kiberone.chat.audio.eq.v1'
const SETTINGS_ROOT_KEY = 'chatAudioEqualizer'

export const EQ_BAND_FREQUENCIES = Object.freeze([
    31, 43, 63, 87, 125, 175, 250, 350, 500, 700, 1000, 1400, 2000, 2800, 4000, 5600, 8000, 11200,
    16000, 22000
])

export const EQ_BAND_MIN_DB = -15
export const EQ_BAND_MAX_DB = 15
export const EQ_PREAMP_MIN_DB = -25
export const EQ_PREAMP_MAX_DB = 20
export const EQ_NORMALIZATION_TARGET_MIN_DEFAULT = -9
export const EQ_NORMALIZATION_TARGET_MAX_DEFAULT = 0
export const EQ_PRESET_LIMIT = 48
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

export const useChatGlobalAudioStore = defineStore('chatGlobalAudioStore', () => {
    const isVisible = ref(false)
    const teleportTarget = ref('body')
    const setTeleportTarget = (value) => {
        teleportTarget.value = value || 'body'
    }
    const trackId = ref('')
    const src = ref('')
    const fileName = ref('')

    const isPlaying = ref(false)
    const currentTime = ref(0)
    const duration = ref(0)

    const showEqualizer = ref(false)
    const playbackRate = ref(1)
    const loopEnabled = ref(false)
    const repeatMode = ref('none') // 'none' | 'all' | 'one'
    const pitchSemitone = ref(0)
    const volume = ref(1)

    const eqBandGains = ref(normalizeEqBandGains([]))
    const eqPreampDb = ref(0)
    const eqEnabled = ref(true)
    const eqBandsEnabled = ref(true)
    const eqDynamicsEnabled = ref(true)
    const eqNormalizeEnabled = ref(true)
    const eqNormalizationTargetMinDb = ref(EQ_NORMALIZATION_TARGET_MIN_DEFAULT)
    const eqNormalizationTargetMaxDb = ref(EQ_NORMALIZATION_TARGET_MAX_DEFAULT)
    const eqRealtimeCompressionDb = ref(0)

    const reverbEnabled = ref(false)
    const reverbDryWet = ref(0.15)
    const reverbDecay = ref(2)
    const reverbPreDelay = ref(20)
    const reverbMode = ref('simple')

    const eqCustomPresets = ref([])
    const eqSelectedPresetId = ref('system-flat')
    const isSavingSettings = ref(false)

    const playRequestId = ref(0)
    const pauseRequestId = ref(0)

    const eqPresets = computed(() => [
        ...SYSTEM_PRESETS.map((item) => normalizePreset({ ...item, system: true }, item.id)),
        ...eqCustomPresets.value
    ])

    const currentTrack = computed(() => {
        if (!src.value) return null
        return {
            id: trackId.value,
            src: src.value,
            fileName: fileName.value
        }
    })

    const maxPositiveEqDb = computed(() => {
        const positiveBands = eqBandsEnabled.value
            ? eqBandGains.value
                  .map((item) => Math.max(0, Number(item || 0)))
                  .filter((item) => item > 0)
            : []
        const bandsPeak = positiveBands.length ? Math.max(...positiveBands) : 0
        const bandsMean = positiveBands.length
            ? positiveBands.reduce((sum, value) => sum + value, 0) / positiveBands.length
            : 0
        const bandsEnvelope = bandsPeak + Math.max(0, bandsMean - 1.5) * 0.9
        const preampMax = Math.max(0, Number(eqPreampDb.value || 0))
        return bandsEnvelope + preampMax
    })

    const eqSafetyCompensationDb = computed(() => {
        const safePositive = Math.max(0, Number(maxPositiveEqDb.value || 0))
        const adaptiveCut = safePositive * EQ_PREAMP_SAFETY_RATIO
        const cappedCut = Math.min(EQ_PREAMP_SAFETY_MAX_CUT_DB, adaptiveCut)
        return -Math.max(0, cappedCut)
    })

    const eqCurrentCompensationDb = computed(() => {
        const rawCompensation = eqEnabled.value ? eqSafetyCompensationDb.value : 0
        if (!eqEnabled.value || !eqNormalizeEnabled.value) return 0
        const minDb = Math.min(eqNormalizationTargetMinDb.value, eqNormalizationTargetMaxDb.value)
        const maxDb = Math.max(eqNormalizationTargetMinDb.value, eqNormalizationTargetMaxDb.value)
        return clamp(rawCompensation, minDb, maxDb)
    })

    const eqNormalizationMultiplier = computed(() =>
        Number(Math.pow(10, Number(eqCurrentCompensationDb.value || 0) / 20).toFixed(4))
    )

    const eqTargetLoudnessDb = computed(() =>
        Number((eqPreampDb.value + eqCurrentCompensationDb.value).toFixed(2))
    )

    const equalizerBands = computed(() =>
        EQ_BAND_FREQUENCIES.map((frequency, index) => ({
            index,
            frequency,
            label:
                frequency >= 1000
                    ? `${String((frequency / 1000).toFixed(frequency % 1000 ? 1 : 0)).replace('.', ',')}k`
                    : String(frequency)
        }))
    )

    const eqPresetOptions = computed(() =>
        eqPresets.value.map((preset) => ({
            value: preset.id,
            label: preset.name,
            deletable: !preset.system
        }))
    )

    const setEqBand = (index, value) => {
        const target = Number(index)
        if (!Number.isInteger(target) || target < 0 || target >= eqBandGains.value.length) return
        const next = [...eqBandGains.value]
        next[target] = normalizeEqBandGain(value)
        eqBandGains.value = next
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setEqBands = (values) => {
        eqBandGains.value = normalizeEqBandGains(values)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setEqPreamp = (value) => {
        eqPreampDb.value = normalizeEqPreampDb(value)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setEqEnabled = (value) => {
        eqEnabled.value = Boolean(value)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setEqBandsEnabled = (value) => {
        eqBandsEnabled.value = Boolean(value)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setEqDynamicsEnabled = (value) => {
        eqDynamicsEnabled.value = Boolean(value)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setEqNormalizeEnabled = (value) => {
        eqNormalizeEnabled.value = Boolean(value)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setEqNormalizationTargetMin = (value) => {
        eqNormalizationTargetMinDb.value = clamp(
            value,
            EQ_NORMALIZATION_MIN_DB,
            EQ_NORMALIZATION_MAX_DB
        )
        if (eqNormalizationTargetMinDb.value > eqNormalizationTargetMaxDb.value) {
            eqNormalizationTargetMaxDb.value = eqNormalizationTargetMinDb.value
        }
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setEqNormalizationTargetMax = (value) => {
        eqNormalizationTargetMaxDb.value = clamp(
            value,
            EQ_NORMALIZATION_MIN_DB,
            EQ_NORMALIZATION_MAX_DB
        )
        if (eqNormalizationTargetMaxDb.value < eqNormalizationTargetMinDb.value) {
            eqNormalizationTargetMinDb.value = eqNormalizationTargetMaxDb.value
        }
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setReverbEnabled = (value) => {
        reverbEnabled.value = Boolean(value)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setReverbDryWet = (value) => {
        reverbDryWet.value = clamp(value, 0, 1)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setReverbDecay = (value) => {
        reverbDecay.value = clamp(value, 0.1, 10)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setReverbPreDelay = (value) => {
        reverbPreDelay.value = clamp(value, 0, 100)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setReverbMode = (value) => {
        reverbMode.value = String(value || '') === 'advanced' ? 'advanced' : 'simple'
        queueSettingsPersist()
    }

    const setPlaybackRate = (value) => {
        playbackRate.value = clamp(value, 0.5, 2)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setLoopEnabled = (value) => {
        loopEnabled.value = Boolean(value)
        repeatMode.value = loopEnabled.value ? 'one' : 'none'
        queueSettingsPersist()
    }

    const setRepeatMode = (value) => {
        const next = String(value || 'none')
        repeatMode.value = next
        loopEnabled.value = next === 'one'
        queueSettingsPersist()
    }

    const setPitchSemitone = (value) => {
        pitchSemitone.value = clamp(value, -12, 12)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const setVolume = (value) => {
        volume.value = clamp(value, 0, 1)
        autoDeselectPreset()
        queueSettingsPersist()
    }

    const applyEqPresetById = (presetId) => {
        const normalizedId = String(presetId || '').trim()
        const preset = eqPresets.value.find((item) => item.id === normalizedId)
        if (!preset) {
            eqSelectedPresetId.value = ''
            return
        }
        eqSelectedPresetId.value = preset.id
        eqBandGains.value = normalizeEqBandGains(preset.bands)
        eqPreampDb.value = normalizeEqPreampDb(preset.preampDb)
        eqEnabled.value = Boolean(preset.eqEnabled)
        eqBandsEnabled.value = Boolean(preset.eqBandsEnabled)
        eqDynamicsEnabled.value = Boolean(preset.eqDynamicsEnabled)
        eqNormalizeEnabled.value = Boolean(preset.normalizeEnabled)
        eqNormalizationTargetMinDb.value = clamp(
            preset.normalizationTargetMinDb,
            EQ_NORMALIZATION_MIN_DB,
            EQ_NORMALIZATION_MAX_DB
        )
        eqNormalizationTargetMaxDb.value = clamp(
            preset.normalizationTargetMaxDb,
            EQ_NORMALIZATION_MIN_DB,
            EQ_NORMALIZATION_MAX_DB
        )
        volume.value = clamp(preset.volume, 0, 1)
        reverbEnabled.value = Boolean(preset.reverbEnabled)
        reverbDryWet.value = clamp(preset.reverbDryWet, 0, 1)
        reverbDecay.value = clamp(preset.reverbDecay, 0.1, 10)
        reverbPreDelay.value = clamp(preset.reverbPreDelay, 0, 100)
        reverbMode.value =
            String(preset.reverbMode || 'simple') === 'advanced' ? 'advanced' : 'simple'
        playbackRate.value = clamp(preset.playbackRate, 0.5, 2)
        pitchSemitone.value = clamp(preset.pitchSemitone, -12, 12)
        loopEnabled.value = Boolean(preset.loopEnabled)
        repeatMode.value = String(preset.repeatMode || (preset.loopEnabled ? 'one' : 'none'))
        queueSettingsPersist()
    }

    const buildCurrentPresetPayload = () => ({
        bands: [...eqBandGains.value],
        preampDb: eqPreampDb.value,
        eqEnabled: eqEnabled.value,
        eqBandsEnabled: eqBandsEnabled.value,
        eqDynamicsEnabled: eqDynamicsEnabled.value,
        normalizeEnabled: eqNormalizeEnabled.value,
        normalizationTargetMinDb: eqNormalizationTargetMinDb.value,
        normalizationTargetMaxDb: eqNormalizationTargetMaxDb.value,
        volume: volume.value,
        reverbEnabled: reverbEnabled.value,
        reverbDryWet: reverbDryWet.value,
        reverbDecay: reverbDecay.value,
        reverbPreDelay: reverbPreDelay.value,
        reverbMode: reverbMode.value,
        playbackRate: playbackRate.value,
        pitchSemitone: pitchSemitone.value,
        loopEnabled: loopEnabled.value,
        repeatMode: repeatMode.value
    })

    const addEqPreset = (name) => {
        const title = normalizePresetName(name, `Пресет ${eqCustomPresets.value.length + 1}`)
        const next = normalizePreset(
            {
                id: `custom-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
                name: title,
                ...buildCurrentPresetPayload(),
                system: false
            },
            ''
        )
        eqCustomPresets.value = normalizeCustomPresets([...eqCustomPresets.value, next])
        eqSelectedPresetId.value = next.id
        queueSettingsPersist()
        return next
    }

    const saveCurrentToSelectedPreset = () => {
        const selectedId = String(eqSelectedPresetId.value || '').trim()
        if (!selectedId) return addEqPreset('')
        const index = eqCustomPresets.value.findIndex((item) => item.id === selectedId)
        if (index === -1) return addEqPreset('')
        const updated = normalizePreset(
            {
                ...eqCustomPresets.value[index],
                ...buildCurrentPresetPayload(),
                system: false
            },
            selectedId
        )
        const next = [...eqCustomPresets.value]
        next[index] = updated
        eqCustomPresets.value = normalizeCustomPresets(next)
        queueSettingsPersist()
        return updated
    }

    const deleteEqPreset = (presetId) => {
        const targetId = String(presetId || '').trim()
        if (!targetId) return
        eqCustomPresets.value = normalizeCustomPresets(
            eqCustomPresets.value.filter((item) => item.id !== targetId)
        )
        if (eqSelectedPresetId.value === targetId) {
            eqSelectedPresetId.value = 'system-flat'
            applyEqPresetById('system-flat')
        } else {
            queueSettingsPersist()
        }
    }

    const resetEqualizer = () => {
        eqBandGains.value = normalizeEqBandGains([])
        eqPreampDb.value = 0
        eqEnabled.value = true
        eqBandsEnabled.value = true
        eqDynamicsEnabled.value = true
        eqNormalizeEnabled.value = true
        eqNormalizationTargetMinDb.value = EQ_NORMALIZATION_TARGET_MIN_DEFAULT
        eqNormalizationTargetMaxDb.value = EQ_NORMALIZATION_TARGET_MAX_DEFAULT
        volume.value = 1
        reverbEnabled.value = false
        reverbDryWet.value = 0.15
        reverbDecay.value = 2
        reverbPreDelay.value = 20
        reverbMode.value = 'simple'
        playbackRate.value = 1
        pitchSemitone.value = 0
        loopEnabled.value = false
        repeatMode.value = 'none'
        eqSelectedPresetId.value = 'system-flat'
        queueSettingsPersist()
    }

    const requestPlay = () => {
        playRequestId.value += 1
    }

    const requestPause = () => {
        pauseRequestId.value += 1
    }

    const setTrack = (track) => {
        const nextSrc = normalizeMediaUrl(track?.src || '')
        if (!nextSrc) return false
        trackId.value = String(track?.id || nextSrc)
        src.value = nextSrc
        fileName.value = String(track?.fileName || '')
        isVisible.value = true
        return true
    }

    const playTrack = (track) => {
        if (!setTrack(track)) return
        requestPlay()
    }

    const toggleTrack = (track) => {
        const nextSrc = normalizeMediaUrl(track?.src || '')
        if (!nextSrc) return
        const nextTrackId = String(track?.id || nextSrc)
        const sameTrack = nextTrackId === trackId.value && src.value === nextSrc
        if (sameTrack) {
            if (!isVisible.value) isVisible.value = true
            if (isPlaying.value) requestPause()
            else requestPlay()
            return
        }
        playTrack(track)
    }

    const close = () => {
        requestPause()
        isVisible.value = false
        isPlaying.value = false
        currentTime.value = 0
        duration.value = 0
        showEqualizer.value = false
    }

    const resetOnLogout = () => {
        close()
        trackId.value = ''
        src.value = ''
        fileName.value = ''
        currentTime.value = 0
        duration.value = 0
    }

    const setPlayingState = (value) => {
        isPlaying.value = Boolean(value)
    }

    const setCurrentTime = (value) => {
        currentTime.value = Math.max(0, Number(value || 0))
    }

    const setDuration = (value) => {
        duration.value = Math.max(0, Number(value || 0))
    }

    const setRealtimeCompressionDb = (value) => {
        eqRealtimeCompressionDb.value = Number.isFinite(Number(value)) ? Number(value) : 0
    }

    const buildEqSettingsSnapshot = () => ({
        version: 1,
        eqBandGains: [...eqBandGains.value],
        eqPreampDb: eqPreampDb.value,
        eqEnabled: eqEnabled.value,
        eqBandsEnabled: eqBandsEnabled.value,
        eqDynamicsEnabled: eqDynamicsEnabled.value,
        eqNormalizeEnabled: eqNormalizeEnabled.value,
        eqNormalizationTargetMinDb: eqNormalizationTargetMinDb.value,
        eqNormalizationTargetMaxDb: eqNormalizationTargetMaxDb.value,
        eqCustomPresets: eqCustomPresets.value.map((item) => ({ ...item })),
        eqSelectedPresetId: eqSelectedPresetId.value,
        playbackRate: playbackRate.value,
        pitchSemitone: pitchSemitone.value,
        volume: volume.value,
        reverbEnabled: reverbEnabled.value,
        reverbDryWet: reverbDryWet.value,
        reverbDecay: reverbDecay.value,
        reverbPreDelay: reverbPreDelay.value,
        reverbMode: reverbMode.value,
        loopEnabled: loopEnabled.value,
        repeatMode: repeatMode.value
    })

    const applyEqSettingsSnapshot = (raw) => {
        const data = parseObjectSafe(raw)
        if (!data) return false
        eqBandGains.value = normalizeEqBandGains(data.eqBandGains)
        eqPreampDb.value = normalizeEqPreampDb(data.eqPreampDb)
        eqEnabled.value = data.eqEnabled === undefined ? true : Boolean(data.eqEnabled)
        eqBandsEnabled.value =
            data.eqBandsEnabled === undefined ? true : Boolean(data.eqBandsEnabled)
        eqDynamicsEnabled.value =
            data.eqDynamicsEnabled === undefined ? true : Boolean(data.eqDynamicsEnabled)
        eqNormalizeEnabled.value =
            data.eqNormalizeEnabled === undefined ? true : Boolean(data.eqNormalizeEnabled)
        eqNormalizationTargetMinDb.value = clamp(
            data.eqNormalizationTargetMinDb ?? EQ_NORMALIZATION_TARGET_MIN_DEFAULT,
            EQ_NORMALIZATION_MIN_DB,
            EQ_NORMALIZATION_MAX_DB
        )
        eqNormalizationTargetMaxDb.value = clamp(
            data.eqNormalizationTargetMaxDb ?? EQ_NORMALIZATION_TARGET_MAX_DEFAULT,
            EQ_NORMALIZATION_MIN_DB,
            EQ_NORMALIZATION_MAX_DB
        )
        const hasLegacyNormalizationRange =
            Number(data.eqNormalizationTargetMinDb) === -25 &&
            Number(data.eqNormalizationTargetMaxDb) === 0
        if (hasLegacyNormalizationRange) {
            eqNormalizationTargetMinDb.value = EQ_NORMALIZATION_TARGET_MIN_DEFAULT
            eqNormalizationTargetMaxDb.value = EQ_NORMALIZATION_TARGET_MAX_DEFAULT
        }
        const hasFlatBands = eqBandGains.value.every((item) => Math.abs(Number(item || 0)) < 0.001)
        const looksLikeLegacySilentPreamp =
            Number(eqPreampDb.value) <= EQ_PREAMP_MIN_DB && hasFlatBands
        if (looksLikeLegacySilentPreamp) {
            eqPreampDb.value = 0
        }
        if (eqNormalizationTargetMinDb.value > eqNormalizationTargetMaxDb.value) {
            eqNormalizationTargetMaxDb.value = eqNormalizationTargetMinDb.value
        }
        eqCustomPresets.value = normalizeCustomPresets(data.eqCustomPresets)
        const selectedPreset = String(data.eqSelectedPresetId || '').trim()
        eqSelectedPresetId.value = eqPresets.value.some((item) => item.id === selectedPreset)
            ? selectedPreset
            : 'system-flat'
        playbackRate.value = clamp(data.playbackRate ?? 1, 0.5, 2)
        pitchSemitone.value = clamp(data.pitchSemitone ?? 0, -12, 12)
        volume.value = clamp(data.volume ?? 1, 0, 1)
        reverbEnabled.value = Boolean(data.reverbEnabled)
        reverbDryWet.value = clamp(data.reverbDryWet ?? 0.15, 0, 1)
        reverbDecay.value = clamp(data.reverbDecay ?? 2, 0.1, 10)
        reverbPreDelay.value = clamp(data.reverbPreDelay ?? 20, 0, 100)
        reverbMode.value =
            String(data.reverbMode || 'simple') === 'advanced' ? 'advanced' : 'simple'
        loopEnabled.value = Boolean(data.loopEnabled)
        if (data.repeatMode !== undefined) {
            const mode = String(data.repeatMode)
            repeatMode.value = ['none', 'one', 'all'].includes(mode) ? mode : 'none'
        } else if (data.loopEnabled !== undefined) {
            repeatMode.value = data.loopEnabled ? 'one' : 'none'
        } else {
            repeatMode.value = 'none'
        }
        return true
    }

    const resolveLocalSettingsKey = () => {
        try {
            const userStore = useUserStore()
            const userId = userStore?.user?.id
            if (userId) return `${LOCAL_EQ_SETTINGS_KEY}.${userId}`
        } catch {
            // ignore store access errors outside active pinia
        }
        return LOCAL_EQ_SETTINGS_KEY
    }

    const loadEqFromUserSettings = (settingsRaw) => {
        let restored = false
        const settingsObject = parseObjectSafe(settingsRaw)
        if (settingsObject && settingsObject[SETTINGS_ROOT_KEY]) {
            restored = applyEqSettingsSnapshot(settingsObject[SETTINGS_ROOT_KEY])
        }
        if (!restored && typeof localStorage !== 'undefined') {
            restored = applyEqSettingsSnapshot(localStorage.getItem(resolveLocalSettingsKey()))
        }
        if (!restored) {
            applyEqPresetById('system-flat')
        }
    }

    let persistTimer = 0
    let persistInProgress = false
    let persistQueued = false
    let suppressAutoPersist = false

    const persistEqToLocal = () => {
        if (typeof localStorage === 'undefined') return
        try {
            localStorage.setItem(resolveLocalSettingsKey(), JSON.stringify(buildEqSettingsSnapshot()))
        } catch {
            // ignore storage write errors
        }
    }

    const persistEqToBackend = async () => {
        if (suppressAutoPersist) return
        if (persistInProgress) {
            persistQueued = true
            return
        }
        const userStore = useUserStore()
        if (!userStore?.user?.id) {
            persistEqToLocal()
            return
        }

        persistInProgress = true
        isSavingSettings.value = true
        try {
            const currentRaw = userStore.user?.settings
            let settingsObject = parseObjectSafe(currentRaw) || {}
            const storageUser =
                typeof localStorage !== 'undefined'
                    ? parseObjectSafe(localStorage.getItem('loggedInUser'))
                    : null
            if (
                (!settingsObject || Object.keys(settingsObject).length === 0) &&
                storageUser?.settings
            ) {
                settingsObject = parseObjectSafe(storageUser.settings) || {}
            }

            const merged = {
                ...settingsObject,
                [SETTINGS_ROOT_KEY]: buildEqSettingsSnapshot()
            }

            persistEqToLocal()
            await userStore.saveSettings(merged, { immediate: true })
        } finally {
            isSavingSettings.value = false
            persistInProgress = false
            if (persistQueued) {
                persistQueued = false
                void persistEqToBackend()
            }
        }
    }

    const flushPendingEqPersist = () => {
        if (!persistTimer) return
        clearTimeout(persistTimer)
        persistTimer = 0
        void persistEqToBackend()
    }

    if (typeof window !== 'undefined') {
        window.addEventListener('pagehide', flushPendingEqPersist)
    }

    const queueSettingsPersist = () => {
        if (suppressAutoPersist) return
        persistEqToLocal()
        if (persistTimer) {
            clearTimeout(persistTimer)
            persistTimer = 0
        }
        persistTimer = window.setTimeout(() => {
            persistTimer = 0
            void persistEqToBackend()
        }, 300)
    }

    const autoDeselectPreset = () => {
        const selectedId = String(eqSelectedPresetId.value || '').trim()
        if (!selectedId) return
        const selectedPreset = eqPresets.value.find((item) => item.id === selectedId)
        if (!selectedPreset) {
            eqSelectedPresetId.value = ''
            return
        }
        const currentSnapshot = buildCurrentPresetPayload()
        const isSame =
            JSON.stringify(normalizeEqBandGains(selectedPreset.bands)) ===
                JSON.stringify(normalizeEqBandGains(currentSnapshot.bands)) &&
            Number(selectedPreset.preampDb || 0) === Number(currentSnapshot.preampDb || 0) &&
            Boolean(selectedPreset.eqEnabled) === Boolean(currentSnapshot.eqEnabled) &&
            Boolean(selectedPreset.eqBandsEnabled) === Boolean(currentSnapshot.eqBandsEnabled) &&
            Boolean(selectedPreset.eqDynamicsEnabled) ===
                Boolean(currentSnapshot.eqDynamicsEnabled) &&
            Boolean(selectedPreset.normalizeEnabled) ===
                Boolean(currentSnapshot.normalizeEnabled) &&
            Number(selectedPreset.normalizationTargetMinDb || 0) ===
                Number(currentSnapshot.normalizationTargetMinDb || 0) &&
            Number(selectedPreset.normalizationTargetMaxDb || 0) ===
                Number(currentSnapshot.normalizationTargetMaxDb || 0) &&
            Number(selectedPreset.volume || 1) === Number(currentSnapshot.volume || 1) &&
            Boolean(selectedPreset.reverbEnabled) === Boolean(currentSnapshot.reverbEnabled) &&
            Number(selectedPreset.reverbDryWet || 0) ===
                Number(currentSnapshot.reverbDryWet || 0) &&
            Number(selectedPreset.reverbDecay || 0) === Number(currentSnapshot.reverbDecay || 0) &&
            Number(selectedPreset.reverbPreDelay || 0) ===
                Number(currentSnapshot.reverbPreDelay || 0) &&
            String(selectedPreset.reverbMode || 'simple') ===
                String(currentSnapshot.reverbMode || 'simple') &&
            Number(selectedPreset.playbackRate || 1) ===
                Number(currentSnapshot.playbackRate || 1) &&
            Number(selectedPreset.pitchSemitone || 0) ===
                Number(currentSnapshot.pitchSemitone || 0) &&
            Boolean(selectedPreset.loopEnabled) === Boolean(currentSnapshot.loopEnabled) &&
            String(selectedPreset.repeatMode || 'none') ===
                String(currentSnapshot.repeatMode || 'none')
        if (!isSame) eqSelectedPresetId.value = ''
    }

    const initFromUserSettings = (settingsRaw) => {
        suppressAutoPersist = true
        try {
            loadEqFromUserSettings(settingsRaw)
        } finally {
            suppressAutoPersist = false
        }
    }

    return {
        isVisible,
        trackId,
        src,
        fileName,
        currentTrack,
        isPlaying,
        currentTime,
        duration,
        showEqualizer,
        playbackRate,
        pitchSemitone,
        volume,
        eqBandGains,
        eqPreampDb,
        eqEnabled,
        eqBandsEnabled,
        eqDynamicsEnabled,
        eqNormalizeEnabled,
        eqNormalizationTargetMinDb,
        eqNormalizationTargetMaxDb,
        eqRealtimeCompressionDb,
        eqCurrentCompensationDb,
        eqSafetyCompensationDb,
        eqNormalizationMultiplier,
        eqTargetLoudnessDb,
        equalizerBands,
        eqPresets,
        eqPresetOptions,
        eqSelectedPresetId,
        eqCustomPresets,
        reverbEnabled,
        reverbDryWet,
        reverbDecay,
        reverbPreDelay,
        reverbMode,
        isSavingSettings,
        playRequestId,
        pauseRequestId,
        playTrack,
        toggleTrack,
        loopEnabled,
        setLoopEnabled,
        repeatMode,
        setRepeatMode,
        close,
        setPlayingState,
        setCurrentTime,
        setDuration,
        setRealtimeCompressionDb,
        setPlaybackRate,
        setPitchSemitone,
        setVolume,
        setEqBand,
        setEqBands,
        setEqPreamp,
        setEqEnabled,
        setEqBandsEnabled,
        setEqDynamicsEnabled,
        setEqNormalizeEnabled,
        setEqNormalizationTargetMin,
        setEqNormalizationTargetMax,
        setReverbEnabled,
        setReverbDryWet,
        setReverbDecay,
        setReverbPreDelay,
        setReverbMode,
        applyEqPresetById,
        addEqPreset,
        saveCurrentToSelectedPreset,
        deleteEqPreset,
        resetEqualizer,
        resetOnLogout,
        initFromUserSettings,
        persistEqToBackend,
        teleportTarget,
        setTeleportTarget
    }
})
