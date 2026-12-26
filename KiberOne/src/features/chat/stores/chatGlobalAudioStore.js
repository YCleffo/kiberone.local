import { computed, onScopeDispose, ref } from 'vue'
import { defineStore } from 'pinia'
import { normalizeMediaUrl } from '@/shared/media/fileHelpers.js'
import { useUserStore } from '@/features/student/public/user.js'

const LOCAL_EQ_SETTINGS_KEY = 'kiberone.chat.audio.eq.v1'
const SETTINGS_ROOT_KEY = 'chatAudioEqualizer'

import {
    EQ_BAND_FREQUENCIES, EQ_PREAMP_MIN_DB, EQ_NORMALIZATION_TARGET_MIN_DEFAULT, EQ_NORMALIZATION_TARGET_MAX_DEFAULT,
    EQ_PREAMP_SAFETY_RATIO, EQ_PREAMP_SAFETY_MAX_CUT_DB, EQ_NORMALIZATION_MIN_DB, EQ_NORMALIZATION_MAX_DB,
    clamp, normalizeEqBandGain, normalizeEqBandGains, normalizeEqPreampDb,
    AUDIO_EFFECT_PARAMETERS, normalizeEffectValue, COMPRESSOR_PARAMETERS, normalizeCompressorSettings, parseObjectSafe
} from './audioEqualizerSettings.js'
export {
    EQ_BAND_FREQUENCIES, EQ_BAND_MIN_DB, EQ_BAND_MAX_DB, EQ_PREAMP_MIN_DB,
    EQ_PREAMP_MAX_DB, EQ_NORMALIZATION_TARGET_MIN_DEFAULT, EQ_NORMALIZATION_TARGET_MAX_DEFAULT
} from './audioEqualizerSettings.js'

export const useChatGlobalAudioStore = defineStore('chatGlobalAudioStore', () => {
    const isVisible = ref(false)
    const teleportTarget = ref('body')
    const setTeleportTarget = (value) => {
        teleportTarget.value = value || 'body'
    }
    const trackId = ref('')
    const isVoiceTrack = computed(() => trackId.value.startsWith('voice:'))
    const src = ref('')
    const fileName = ref('')

    const isPlaying = ref(false)
    const currentTime = ref(0)
    const duration = ref(0)
    const durationHint = ref(0)

    const showEqualizer = ref(false)
    const playbackRate = ref(AUDIO_EFFECT_PARAMETERS.playbackRate.default)
    const loopEnabled = ref(false)
    const repeatMode = ref('none') // 'none' | 'all' | 'one'
    const pitchSemitone = ref(AUDIO_EFFECT_PARAMETERS.pitchSemitone.default)
    const volume = ref(1)

    const eqBandGains = ref(normalizeEqBandGains([]))
    const eqPreampDb = ref(AUDIO_EFFECT_PARAMETERS.eqPreampDb.default)
    const eqEnabled = ref(true)
    const eqBandsEnabled = ref(true)
    const eqDynamicsEnabled = ref(true)
    const eqNormalizeEnabled = ref(true)
    const eqNormalizationTargetMinDb = ref(EQ_NORMALIZATION_TARGET_MIN_DEFAULT)
    const eqNormalizationTargetMaxDb = ref(EQ_NORMALIZATION_TARGET_MAX_DEFAULT)
    const eqRealtimeCompressionDb = ref(0)

    const reverbEnabled = ref(false)
    const reverbDryWet = ref(AUDIO_EFFECT_PARAMETERS.reverbDryWet.default)
    const reverbDecay = ref(AUDIO_EFFECT_PARAMETERS.reverbDecay.default)
    const reverbPreDelay = ref(AUDIO_EFFECT_PARAMETERS.reverbPreDelay.default)
    const eqAdvanced = ref(false)
    const compressorSettings = ref(normalizeCompressorSettings())
    const isSavingSettings = ref(false)

    const playRequestId = ref(0)
    const pauseRequestId = ref(0)
    const seekRequest = ref(null)

    const effectivePlaybackRate = computed(() =>
        clamp(playbackRate.value * Math.pow(2, pitchSemitone.value / 12), 0.25, 4)
    )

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

    const eqAppliedCompensationDb = computed(() => {
        if (!eqEnabled.value) return 0
        if (eqNormalizeEnabled.value) return eqCurrentCompensationDb.value
        return eqDynamicsEnabled.value ? eqSafetyCompensationDb.value : 0
    })

    const eqTargetLoudnessDb = computed(() =>
        eqEnabled.value ? Number((eqPreampDb.value + eqAppliedCompensationDb.value).toFixed(2)) : 0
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

    const setEqBand = (index, value) => {
        const target = Number(index)
        if (!Number.isInteger(target) || target < 0 || target >= eqBandGains.value.length) return
        const next = [...eqBandGains.value]
        next[target] = normalizeEqBandGain(value)
        eqBandGains.value = next
        queueSettingsPersist()
    }

    const setEqBands = (values) => {
        eqBandGains.value = normalizeEqBandGains(values)
        queueSettingsPersist()
    }

    const setEqPreamp = (value) => {
        eqPreampDb.value = normalizeEqPreampDb(value)
        queueSettingsPersist()
    }

    const setEqEnabled = (value) => {
        eqEnabled.value = Boolean(value)
        queueSettingsPersist()
    }

    const setEqBandsEnabled = (value) => {
        eqBandsEnabled.value = Boolean(value)
        queueSettingsPersist()
    }

    const setEqDynamicsEnabled = (value) => {
        eqDynamicsEnabled.value = Boolean(value)
        queueSettingsPersist()
    }

    const setEqNormalizeEnabled = (value) => {
        eqNormalizeEnabled.value = Boolean(value)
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
        queueSettingsPersist()
    }

    const setReverbEnabled = (value) => {
        reverbEnabled.value = Boolean(value)
        queueSettingsPersist()
    }

    const setReverbDryWet = (value) => {
        reverbDryWet.value = normalizeEffectValue('reverbDryWet', value)
        queueSettingsPersist()
    }

    const setReverbDecay = (value) => {
        reverbDecay.value = normalizeEffectValue('reverbDecay', value)
        queueSettingsPersist()
    }

    const setReverbPreDelay = (value) => {
        reverbPreDelay.value = normalizeEffectValue('reverbPreDelay', value)
        queueSettingsPersist()
    }

    const setEqAdvanced = (value) => {
        eqAdvanced.value = Boolean(value)
        queueSettingsPersist()
    }

    const setCompressorSetting = (key, value) => {
        if (!Object.hasOwn(COMPRESSOR_PARAMETERS, key)) return
        compressorSettings.value = normalizeCompressorSettings({
            ...compressorSettings.value,
            [key]: value
        })
        queueSettingsPersist()
    }

    const setPlaybackRate = (value) => {
        playbackRate.value = normalizeEffectValue('playbackRate', value)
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
        pitchSemitone.value = normalizeEffectValue('pitchSemitone', value)
        queueSettingsPersist()
    }

    const setVolume = (value) => {
        volume.value = clamp(value, 0, 1)
        queueSettingsPersist()
    }

    const resetEqBands = () => {
        eqBandGains.value = normalizeEqBandGains([])
        eqPreampDb.value = AUDIO_EFFECT_PARAMETERS.eqPreampDb.default
        eqBandsEnabled.value = true
        queueSettingsPersist()
    }

    const resetEqualizer = () => {
        eqBandGains.value = normalizeEqBandGains([])
        eqPreampDb.value = AUDIO_EFFECT_PARAMETERS.eqPreampDb.default
        eqEnabled.value = true
        eqBandsEnabled.value = true
        eqDynamicsEnabled.value = true
        eqNormalizeEnabled.value = true
        eqNormalizationTargetMinDb.value = EQ_NORMALIZATION_TARGET_MIN_DEFAULT
        eqNormalizationTargetMaxDb.value = EQ_NORMALIZATION_TARGET_MAX_DEFAULT
        volume.value = 1
        reverbEnabled.value = false
        reverbDryWet.value = AUDIO_EFFECT_PARAMETERS.reverbDryWet.default
        reverbDecay.value = AUDIO_EFFECT_PARAMETERS.reverbDecay.default
        reverbPreDelay.value = AUDIO_EFFECT_PARAMETERS.reverbPreDelay.default
        eqAdvanced.value = false
        compressorSettings.value = normalizeCompressorSettings()
        playbackRate.value = AUDIO_EFFECT_PARAMETERS.playbackRate.default
        pitchSemitone.value = AUDIO_EFFECT_PARAMETERS.pitchSemitone.default
        loopEnabled.value = false
        repeatMode.value = 'none'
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
        const nextId = String(track?.id || nextSrc)
        if (nextId !== trackId.value || nextSrc !== src.value) {
            seekRequest.value = null
            durationHint.value = 0
        }
        const hintedDuration = Number(track?.duration)
        if (Number.isFinite(hintedDuration) && hintedDuration > 0) durationHint.value = hintedDuration
        trackId.value = nextId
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
            setTrack(track)
            if (isPlaying.value) requestPause()
            else requestPlay()
            return
        }
        playTrack(track)
    }

    const requestSeekFraction = (fraction, track = null) => {
        if (!Number.isFinite(Number(fraction))) return
        if (track) {
            const nextSrc = normalizeMediaUrl(track.src)
            if (!nextSrc) return
            const sameTrack = String(track.id || nextSrc) === trackId.value && nextSrc === src.value
            if (!sameTrack) {
                requestPause()
                setTrack(track)
                isPlaying.value = false
                currentTime.value = 0
                setDuration(0)
            } else {
                setTrack(track)
                if (!duration.value) setDuration(0)
            }
        }
        if (!isVisible.value || !src.value) return

        const position = clamp(fraction, 0, 1)
        if (Number.isFinite(duration.value) && duration.value > 0) {
            currentTime.value = position * duration.value
        }
        seekRequest.value = { trackId: trackId.value, fraction: position }
    }

    const completeSeekRequest = (request) => {
        if (seekRequest.value === request) seekRequest.value = null
    }

    const close = () => {
        requestPause()
        isVisible.value = false
        isPlaying.value = false
        currentTime.value = 0
        duration.value = 0
        durationHint.value = 0
        showEqualizer.value = false
        seekRequest.value = null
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
        const numeric = Number(value)
        duration.value = Number.isFinite(numeric) && numeric > 0 ? numeric : durationHint.value
    }

    const setRealtimeCompressionDb = (value) => {
        eqRealtimeCompressionDb.value = Number.isFinite(Number(value)) ? Number(value) : 0
    }

    const toggleEqualizer = () => {
        showEqualizer.value = !showEqualizer.value
    }

    const buildEqSettingsSnapshot = () => ({
        version: 2,
        eqBandGains: [...eqBandGains.value],
        eqPreampDb: eqPreampDb.value,
        eqEnabled: eqEnabled.value,
        eqBandsEnabled: eqBandsEnabled.value,
        eqDynamicsEnabled: eqDynamicsEnabled.value,
        eqNormalizeEnabled: eqNormalizeEnabled.value,
        eqNormalizationTargetMinDb: eqNormalizationTargetMinDb.value,
        eqNormalizationTargetMaxDb: eqNormalizationTargetMaxDb.value,
        playbackRate: playbackRate.value,
        pitchSemitone: pitchSemitone.value,
        volume: volume.value,
        reverbEnabled: reverbEnabled.value,
        reverbDryWet: reverbDryWet.value,
        reverbDecay: reverbDecay.value,
        reverbPreDelay: reverbPreDelay.value,
        eqAdvanced: eqAdvanced.value,
        compressorSettings: { ...compressorSettings.value },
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
            Number(data.version || 1) < 2 &&
            Number(data.eqNormalizationTargetMinDb) === -25 &&
            Number(data.eqNormalizationTargetMaxDb) === 0
        if (hasLegacyNormalizationRange) {
            eqNormalizationTargetMinDb.value = EQ_NORMALIZATION_TARGET_MIN_DEFAULT
            eqNormalizationTargetMaxDb.value = EQ_NORMALIZATION_TARGET_MAX_DEFAULT
        }
        const hasFlatBands = eqBandGains.value.every((item) => Math.abs(Number(item || 0)) < 0.001)
        const looksLikeLegacySilentPreamp =
            Number(data.version || 1) < 2 && Number(eqPreampDb.value) <= EQ_PREAMP_MIN_DB && hasFlatBands
        if (looksLikeLegacySilentPreamp) {
            eqPreampDb.value = AUDIO_EFFECT_PARAMETERS.eqPreampDb.default
        }
        if (eqNormalizationTargetMinDb.value > eqNormalizationTargetMaxDb.value) {
            eqNormalizationTargetMaxDb.value = eqNormalizationTargetMinDb.value
        }
        playbackRate.value = normalizeEffectValue('playbackRate', data.playbackRate)
        pitchSemitone.value = normalizeEffectValue('pitchSemitone', data.pitchSemitone)
        volume.value = clamp(data.volume ?? 1, 0, 1)
        reverbEnabled.value = Boolean(data.reverbEnabled)
        reverbDryWet.value = normalizeEffectValue('reverbDryWet', data.reverbDryWet)
        reverbDecay.value = normalizeEffectValue('reverbDecay', data.reverbDecay)
        reverbPreDelay.value = normalizeEffectValue('reverbPreDelay', data.reverbPreDelay)
        eqAdvanced.value = Boolean(data.eqAdvanced ?? (data.reverbMode === 'advanced'))
        compressorSettings.value = normalizeCompressorSettings(data.compressorSettings)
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
            resetEqualizer()
        }
    }

    let persistTimer = 0
    let persistInProgress = false
    let persistQueued = false
    let suppressAutoPersist = false
    let lastSettingsScope = null
    let lastSettingsSerialized = null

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
            lastSettingsScope = resolveLocalSettingsKey()
            lastSettingsSerialized = JSON.stringify(merged[SETTINGS_ROOT_KEY])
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
        // Стор живёт в effect scope: снимаем слушатель при диспозиции (тесты, HMR).
        onScopeDispose(() => window.removeEventListener('pagehide', flushPendingEqPersist))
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

    const initFromUserSettings = (settingsRaw) => {
        const scope = resolveLocalSettingsKey()
        const serialized = JSON.stringify(parseObjectSafe(settingsRaw)?.[SETTINGS_ROOT_KEY] ?? null)
        if (scope === lastSettingsScope && serialized === lastSettingsSerialized) return
        if (lastSettingsScope !== null && scope !== lastSettingsScope) {
            clearTimeout(persistTimer)
            persistTimer = 0
            persistQueued = false
        }
        lastSettingsScope = scope
        lastSettingsSerialized = serialized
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
        isVoiceTrack,
        src,
        fileName,
        currentTrack,
        isPlaying,
        currentTime,
        duration,
        showEqualizer,
        playbackRate,
        effectivePlaybackRate,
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
        reverbEnabled,
        reverbDryWet,
        reverbDecay,
        reverbPreDelay,
        eqAdvanced,
        compressorSettings,
        isSavingSettings,
        playRequestId,
        pauseRequestId,
        seekRequest,
        requestSeekFraction,
        requestPause,
        completeSeekRequest,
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
        toggleEqualizer,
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
        setEqAdvanced,
        setCompressorSetting,
        resetEqualizer,
        resetEqBands,
        resetOnLogout,
        initFromUserSettings,
        persistEqToBackend,
        teleportTarget,
        setTeleportTarget
    }
})
