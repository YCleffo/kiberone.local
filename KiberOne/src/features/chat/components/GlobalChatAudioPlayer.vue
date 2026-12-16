<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import ChatAudioEqualizerPanel from './ChatAudioEqualizerPanel.vue'
import AudioPlayerShell from './AudioPlayerShell.vue'
import AudioPlaybackOptions from './AudioPlaybackOptions.vue'
import AudioTimeline from './AudioTimeline.vue'
import AudioTransportControls from './AudioTransportControls.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'
import {
    EQ_BAND_FREQUENCIES,
    useChatGlobalAudioStore
} from '@/features/chat/stores/chatGlobalAudioStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { getMediaFileName, normalizeMediaUrl } from '@/shared/media/fileHelpers.js'
import { formatMediaTime, parseMediaTrackName } from '@/features/media/lib/mediaHelpers.js'

const playerStore = useChatGlobalAudioStore()
const userStore = useUserStore()
const chatStore = useChatStore()
const errorModalStore = useErrorModalStore()
const isCollapsed = ref(true)
const isChatTargetAvailable = ref(false)
const requestedChatTarget = computed(() => playerStore.teleportTarget === '#chat-player-container')
const isInChat = computed(() => requestedChatTarget.value && isChatTargetAvailable.value)
const effectiveTeleportTarget = computed(() => (isInChat.value ? '#chat-player-container' : 'body'))

const refreshChatTargetAvailability = async () => {
    await nextTick()
    isChatTargetAvailable.value = Boolean(document.querySelector('#chat-player-container'))
}

watch(
    () => playerStore.teleportTarget,
    (newTarget) => {
        if (newTarget === '#chat-player-container') {
            isCollapsed.value = false
            void refreshChatTargetAvailability()
        } else {
            isCollapsed.value = true
            isChatTargetAvailable.value = false
        }
    },
    { immediate: true }
)

const audioRef = ref(null)
const audioContextRef = ref(null)
const mediaSourceNodeRef = ref(null)
const preampGainNodeRef = ref(null)
const eqBandNodeRefs = ref([])
const dynamicsNodeRef = ref(null)
const convolverNodeRef = ref(null)
const dryGainNodeRef = ref(null)
const wetGainNodeRef = ref(null)
const masterGainNodeRef = ref(null)
const analyserNodeRef = ref(null)
const sourceIndex = ref(0)
const isSeeking = ref(false)
const reverbKey = ref('')
const playerId = `chat_global_audio_${Math.random().toString(36).slice(2)}`

const previousVolume = ref(1)

const dbToGain = (value) => Math.pow(10, Number(value || 0) / 20)
const clamp = (value, min, max) => Math.max(min, Math.min(max, Number(value || 0)))

const normalizedFileName = computed(() =>
    (playerStore.fileName || getMediaFileName(playerStore.src) || 'audio').trim()
)
const trackMeta = computed(() => parseMediaTrackName(normalizedFileName.value))

const audioTracks = computed(() => {
    if (!chatStore.messages) return []
    return chatStore.messages
        .filter(
            (msg) =>
                msg.media_url &&
                msg.media_url !== 'none' &&
                /\.(mp3|wav|ogg|m4a|aac)($|\?)/i.test(normalizeMediaUrl(msg.media_url))
        )
        .map((msg) => ({
            id: String(msg.id),
            src: normalizeMediaUrl(msg.media_url),
            fileName: getMediaFileName(msg.media_url) || 'audio'
        }))
})

const currentTrackIndex = computed(() => {
    if (!playerStore.trackId) return -1
    return audioTracks.value.findIndex((track) => track.id === playerStore.trackId)
})

const hasPrevTrack = computed(() => {
    if (playerStore.repeatMode === 'all' && audioTracks.value.length > 1) return true
    return currentTrackIndex.value > 0
})

const hasNextTrack = computed(() => {
    if (playerStore.repeatMode === 'all' && audioTracks.value.length > 1) return true
    return currentTrackIndex.value !== -1 && currentTrackIndex.value < audioTracks.value.length - 1
})

const playPrevTrack = () => {
    if (currentTrackIndex.value > 0) {
        const prevTrack = audioTracks.value[currentTrackIndex.value - 1]
        playerStore.playTrack(prevTrack)
    } else if (playerStore.repeatMode === 'all' && audioTracks.value.length > 0) {
        const lastTrack = audioTracks.value[audioTracks.value.length - 1]
        playerStore.playTrack(lastTrack)
    }
}

const playNextTrack = () => {
    if (currentTrackIndex.value !== -1 && currentTrackIndex.value < audioTracks.value.length - 1) {
        const nextTrack = audioTracks.value[currentTrackIndex.value + 1]
        playerStore.playTrack(nextTrack)
    } else if (playerStore.repeatMode === 'all' && audioTracks.value.length > 0) {
        const firstTrack = audioTracks.value[0]
        playerStore.playTrack(firstTrack)
    }
}

const toggleRepeatMode = () => {
    let nextMode = 'none'
    if (playerStore.repeatMode === 'none') {
        nextMode = 'all'
    } else if (playerStore.repeatMode === 'all') {
        nextMode = 'one'
    } else if (playerStore.repeatMode === 'one') {
        nextMode = 'none'
    }
    playerStore.setRepeatMode(nextMode)
}

const toggleMute = () => {
    if (playerStore.volume > 0) {
        previousVolume.value = playerStore.volume
        playerStore.setVolume(0)
    } else {
        playerStore.setVolume(previousVolume.value || 1)
    }
}

const setSpeed = (rate) => {
    playerStore.setPlaybackRate(rate)
}


const effectivePlaybackRate = computed(() => {
    const rate = Number(playerStore.playbackRate || 1)
    const semitone = Number(playerStore.pitchSemitone || 0)
    const factor = Math.pow(2, semitone / 12)
    return Math.max(0.25, Math.min(4, rate * factor))
})

const sourceCandidates = computed(() => {
    const raw = String(playerStore.src || '').trim()
    if (!raw) return []
    const normalized = normalizeMediaUrl(raw)
    const candidates = new Set([normalized, raw])
    try {
        const parsed = new URL(normalized, window.location.origin)
        const hasPort = Boolean(parsed.port)
        const hasUploads = parsed.pathname.includes('/uploads/')
        if (parsed.hostname.startsWith('api.')) {
            const noApiHost = parsed.hostname.replace(/^api\./, '')
            candidates.add(`${parsed.protocol}//${noApiHost}${parsed.pathname}${parsed.search}`)
        }
        if (hasPort) {
            candidates.add(
                `${parsed.protocol}//${parsed.hostname}${parsed.pathname}${parsed.search}`
            )
        }
        if (typeof window !== 'undefined') {
            candidates.add(`${window.location.origin}${parsed.pathname}${parsed.search}`)
            candidates.add(
                `${window.location.protocol}//${window.location.hostname}${parsed.pathname}${parsed.search}`
            )
            if (hasUploads) {
                const uploadsPath = parsed.pathname.replace(/^.*\/uploads\//, '/uploads/')
                candidates.add(`${window.location.origin}${uploadsPath}${parsed.search}`)
                candidates.add(
                    `${window.location.protocol}//${window.location.hostname}${uploadsPath}${parsed.search}`
                )
            }
        }
    } catch {
        if (typeof window !== 'undefined' && raw.startsWith('/')) {
            candidates.add(`${window.location.origin}${raw}`)
            candidates.add(`${window.location.protocol}//${window.location.hostname}${raw}`)
        }
    }
    return Array.from(candidates)
})

const currentAudioSrc = computed(() => {
    if (!sourceCandidates.value.length) return ''
    return sourceCandidates.value[Math.min(sourceIndex.value, sourceCandidates.value.length - 1)]
})

const progressPercent = computed(() => {
    if (!playerStore.duration) return 0
    return Math.min(100, Math.max(0, (playerStore.currentTime / playerStore.duration) * 100))
})

const buildReverbImpulse = (ctx, decaySeconds, preDelayMs) => {
    const safeDecay = Math.max(0.1, Number(decaySeconds || 2))
    const safePreDelay = Math.max(0, Number(preDelayMs || 0))
    const channels = 2
    const durationSeconds = Math.max(1, safeDecay * 2.4)
    const length = Math.floor(ctx.sampleRate * durationSeconds)
    const impulse = ctx.createBuffer(channels, length, ctx.sampleRate)
    const preDelaySamples = Math.floor((safePreDelay / 1000) * ctx.sampleRate)

    for (let channel = 0; channel < channels; channel += 1) {
        const data = impulse.getChannelData(channel)
        for (let i = 0; i < length; i += 1) {
            if (i < preDelaySamples) {
                data[i] = 0
                continue
            }
            const t = (i - preDelaySamples) / Math.max(1, length - preDelaySamples)
            const envelope = Math.pow(1 - t, safeDecay * 0.75)
            data[i] = (Math.random() * 2 - 1) * envelope
        }
    }
    return impulse
}

const applyAudioGraphSettings = () => {
    const preamp = preampGainNodeRef.value
    const bands = eqBandNodeRefs.value
    const compressor = dynamicsNodeRef.value
    const dry = dryGainNodeRef.value
    const wet = wetGainNodeRef.value
    const master = masterGainNodeRef.value
    if (!preamp || !compressor || !dry || !wet || !master) return

    const eqProcessingEnabled = Boolean(playerStore.eqEnabled)
    const eqBandsEnabled = eqProcessingEnabled && Boolean(playerStore.eqBandsEnabled)
    const eqDynamicsEnabled = eqProcessingEnabled && Boolean(playerStore.eqDynamicsEnabled)
    const normalizeEnabled = eqProcessingEnabled && Boolean(playerStore.eqNormalizeEnabled)

    const safetyCompensationDb =
        eqProcessingEnabled && eqDynamicsEnabled
            ? Number(playerStore.eqSafetyCompensationDb || 0)
            : 0
    const normalizeCompensationDb = normalizeEnabled
        ? Number(playerStore.eqCurrentCompensationDb || 0) -
          Number(playerStore.eqSafetyCompensationDb || 0)
        : 0
    const preampDb = eqProcessingEnabled
        ? Number(playerStore.eqPreampDb || 0) + safetyCompensationDb + normalizeCompensationDb
        : 0
    preamp.gain.value = dbToGain(preampDb)

    for (let index = 0; index < bands.length; index += 1) {
        const node = bands[index]
        if (!node) continue
        node.gain.value = eqBandsEnabled ? Number(playerStore.eqBandGains[index] || 0) : 0
    }

    if (eqDynamicsEnabled) {
        compressor.threshold.value = -24
        compressor.knee.value = 30
        compressor.ratio.value = 12
        compressor.attack.value = 0.003
        compressor.release.value = 0.25
    } else {
        compressor.threshold.value = 0
        compressor.knee.value = 0
        compressor.ratio.value = 1
        compressor.attack.value = 0.003
        compressor.release.value = 0.05
    }

    const wetMix =
        eqProcessingEnabled && playerStore.reverbEnabled ? clamp(playerStore.reverbDryWet, 0, 1) : 0
    dry.gain.value = 1 - wetMix
    wet.gain.value = wetMix
    master.gain.value = clamp(playerStore.volume, 0, 1)
}

const rebuildReverbImpulse = () => {
    const ctx = audioContextRef.value
    const convolver = convolverNodeRef.value
    if (!ctx || !convolver) return
    const key = `${Number(playerStore.reverbDecay || 2).toFixed(2)}:${Math.round(Number(playerStore.reverbPreDelay || 0))}`
    if (reverbKey.value === key) return
    reverbKey.value = key
    convolver.buffer = buildReverbImpulse(ctx, playerStore.reverbDecay, playerStore.reverbPreDelay)
}

const ensureAudioGraph = async () => {
    const audioElement = audioRef.value
    if (!audioElement || mediaSourceNodeRef.value) return true
    const Ctx = window.AudioContext || window.webkitAudioContext
    if (!Ctx) return false
    try {
        const ctx = new Ctx()
        const sourceNode = ctx.createMediaElementSource(audioElement)
        const preamp = ctx.createGain()
        const bandNodes = EQ_BAND_FREQUENCIES.map((frequency) => {
            const node = ctx.createBiquadFilter()
            node.type = 'peaking'
            node.frequency.value = frequency
            node.Q.value = 1.1
            node.gain.value = 0
            return node
        })
        const compressor = ctx.createDynamicsCompressor()
        const convolver = ctx.createConvolver()
        const dryGain = ctx.createGain()
        const wetGain = ctx.createGain()
        const master = ctx.createGain()

        const analyser = ctx.createAnalyser()
        analyser.fftSize = 256
        analyser.smoothingTimeConstant = 0.78

        let chain = preamp
        for (let i = 0; i < bandNodes.length; i += 1) {
            chain.connect(bandNodes[i])
            chain = bandNodes[i]
        }

        sourceNode.connect(preamp)
        chain.connect(compressor)
        compressor.connect(analyser)
        analyser.connect(dryGain)
        analyser.connect(convolver)
        convolver.connect(wetGain)
        dryGain.connect(master)
        wetGain.connect(master)
        master.connect(ctx.destination)

        audioContextRef.value = ctx
        mediaSourceNodeRef.value = sourceNode
        preampGainNodeRef.value = preamp
        eqBandNodeRefs.value = bandNodes
        dynamicsNodeRef.value = compressor
        convolverNodeRef.value = convolver
        dryGainNodeRef.value = dryGain
        wetGainNodeRef.value = wetGain
        masterGainNodeRef.value = master
        analyserNodeRef.value = analyser
        if (typeof window !== 'undefined') {
            window.globalPlayerAnalyser = analyser
        }

        rebuildReverbImpulse()
        applyAudioGraphSettings()
        if (ctx.state === 'suspended') await ctx.resume().catch(() => {})
        return true
    } catch {
        return false
    }
}

const destroyAudioGraph = () => {
    try {
        mediaSourceNodeRef.value?.disconnect()
        preampGainNodeRef.value?.disconnect()
        eqBandNodeRefs.value.forEach((node) => node?.disconnect())
        dynamicsNodeRef.value?.disconnect()
        convolverNodeRef.value?.disconnect()
        dryGainNodeRef.value?.disconnect()
        wetGainNodeRef.value?.disconnect()
        masterGainNodeRef.value?.disconnect()
        analyserNodeRef.value?.disconnect()
    } catch {
        // ignore
    }
    if (audioContextRef.value) audioContextRef.value.close().catch(() => {})
    audioContextRef.value = null
    mediaSourceNodeRef.value = null
    preampGainNodeRef.value = null
    eqBandNodeRefs.value = []
    dynamicsNodeRef.value = null
    convolverNodeRef.value = null
    dryGainNodeRef.value = null
    wetGainNodeRef.value = null
    masterGainNodeRef.value = null
    analyserNodeRef.value = null
    reverbKey.value = ''
    if (typeof window !== 'undefined') {
        delete window.globalPlayerAnalyser
    }
}

const pauseAudio = () => {
    if (audioRef.value && !audioRef.value.paused) audioRef.value.pause()
}

const syncGlobalAudioState = () => {
    if (typeof window === 'undefined') return
    const audio = audioRef.value
    window.globalPlayerAudioState = {
        isPlaying:
            Boolean(playerStore.isPlaying) &&
            Boolean(audio && !audio.paused && audio.readyState >= 2),
        currentTime: Number(audio?.currentTime || playerStore.currentTime || 0),
        volume: Number(playerStore.volume || 0),
        hasData: Boolean(audio && audio.readyState >= 2)
    }
}

const tryNextSource = async (autoPlay = false) => {
    const hasFallbackSource = sourceIndex.value < sourceCandidates.value.length - 1
    if (!hasFallbackSource) return false
    sourceIndex.value += 1
    await new Promise((resolve) => setTimeout(resolve, 30))
    if (audioRef.value) audioRef.value.load()
    if (autoPlay) await playAudio()
    return true
}

const playAudio = async () => {
    if (!audioRef.value) return
    try {
        await ensureAudioGraph()
        audioRef.value.playbackRate = effectivePlaybackRate.value
        await audioRef.value.play()
        window.dispatchEvent(new CustomEvent('chat-audio-play', { detail: { playerId } }))
    } catch (error) {
        const switched = await tryNextSource(true)
        if (!switched) {
            void error
        }
    }
}

const togglePlayPause = async () => {
    if (!audioRef.value) return
    if (audioRef.value.paused) await playAudio()
    else pauseAudio()
}

const onLoadedMetadata = () => {
    if (!audioRef.value) return
    playerStore.setDuration(audioRef.value.duration || 0)
}

const onTimeUpdate = () => {
    if (!audioRef.value || isSeeking.value) return
    playerStore.setCurrentTime(audioRef.value.currentTime || 0)
    playerStore.setRealtimeCompressionDb(Number(dynamicsNodeRef.value?.reduction || 0))
    syncGlobalAudioState()
}

const onSeek = (event) => {
    if (!audioRef.value) return
    const nextTime = Number(event.target.value || 0)
    playerStore.setCurrentTime(nextTime)
    audioRef.value.currentTime = nextTime
}

const onPlay = () => {
    playerStore.setPlayingState(true)
    syncGlobalAudioState()
}
const onPause = () => {
    playerStore.setPlayingState(false)
    syncGlobalAudioState()
}

const onEnded = () => {
    if (playerStore.repeatMode === 'one') {
        playAudio()
    } else if (
        currentTrackIndex.value !== -1 &&
        currentTrackIndex.value < audioTracks.value.length - 1
    ) {
        playNextTrack()
    } else if (playerStore.repeatMode === 'all' && audioTracks.value.length > 0) {
        const firstTrack = audioTracks.value[0]
        playerStore.playTrack(firstTrack)
    } else {
        playerStore.setPlayingState(false)
        playerStore.setCurrentTime(playerStore.duration || 0)
    }
}

const onError = async () => {
    const switched = await tryNextSource(playerStore.isPlaying)
    if (!switched) {
        playerStore.close()
        errorModalStore.openErrorModal(
            'Не удалось загрузить медиафайл. Файл отсутствует на сервере или к нему нет доступа.'
        )
    }
}

const onExternalPlayerPlay = (event) => {
    const eventPlayerId = event?.detail?.playerId
    if (eventPlayerId && eventPlayerId !== playerId) pauseAudio()
}

watch(
    () => userStore.user?.settings,
    (settings) => {
        playerStore.initFromUserSettings(settings)
    },
    { immediate: true }
)

watch(
    () => effectivePlaybackRate.value,
    (value) => {
        if (audioRef.value) audioRef.value.playbackRate = value
    }
)

watch(
    () => [
        playerStore.eqEnabled,
        playerStore.eqBandsEnabled,
        playerStore.eqDynamicsEnabled,
        playerStore.eqNormalizeEnabled,
        playerStore.eqPreampDb,
        playerStore.eqCurrentCompensationDb,
        playerStore.eqSafetyCompensationDb,
        playerStore.volume,
        playerStore.reverbEnabled,
        playerStore.reverbDryWet,
        playerStore.reverbDecay,
        playerStore.reverbPreDelay,
        ...(Array.isArray(playerStore.eqBandGains) ? playerStore.eqBandGains : [])
    ],
    () => {
        if (!mediaSourceNodeRef.value) return
        rebuildReverbImpulse()
        applyAudioGraphSettings()
    },
    { deep: true }
)

watch(
    () => playerStore.playRequestId,
    async () => {
        await nextTick()
        await playAudio()
    }
)

watch(
    () => playerStore.pauseRequestId,
    () => {
        pauseAudio()
    }
)

watch(
    () => playerStore.isVisible,
    (visible) => {
        if (!visible) {
            pauseAudio()
            destroyAudioGraph()
            syncGlobalAudioState()
            return
        }
        void nextTick(() => {
            syncGlobalAudioState()
        })
    }
)

watch(
    () => playerStore.src,
    () => {
        sourceIndex.value = 0
        playerStore.setPlayingState(false)
        playerStore.setCurrentTime(0)
        playerStore.setDuration(0)
        syncGlobalAudioState()
    }
)

watch(
    () => playerStore.showEqualizer,
    (isOpen) => {
        if (!isOpen || !mediaSourceNodeRef.value) return
        rebuildReverbImpulse()
        applyAudioGraphSettings()
    }
)

const handleEqOutsidePointerDown = (event) => {
    if (!playerStore.showEqualizer) return
    const target = event.target
    if (!(target instanceof Element)) return
    if (target.closest('.chat-global-player-eq-popover') || target.closest('.audio-eq-toggle')) {
        return
    }
    playerStore.showEqualizer = false
}

onMounted(() => {
    document.addEventListener('pointerdown', handleEqOutsidePointerDown, true)
    void refreshChatTargetAvailability()
    window.addEventListener('chat-audio-play', onExternalPlayerPlay)
})

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', handleEqOutsidePointerDown, true)
    window.removeEventListener('chat-audio-play', onExternalPlayerPlay)
    pauseAudio()
    destroyAudioGraph()
    if (typeof window !== 'undefined') {
        delete window.globalPlayerAnalyser
        delete window.globalPlayerAudioState
    }
})
</script>

<template>
    <teleport :to="effectiveTeleportTarget">
        <transition name="move__bottom">
            <div
                v-if="playerStore.isVisible && playerStore.currentTrack"
                class="chat-global-player f fdc scrollbar"
                :class="{
                    'is-in-chat': isInChat,
                    'is-collapsed': isCollapsed && !isInChat,
                    'is-floating': !isInChat
                }"
            >
                <div
                    v-if="isCollapsed && !isInChat"
                    class="chat-global-player-collapsed-content f faic fjcsb w-100"
                >
                    <AppButton
                        variant="primary"
                        size="sm"
                        icon-only
                        :icon="playerStore.isPlaying ? 'pause' : 'play'"
                        icon-size="14"
                        title="Воспроизведение / Пауза"
                        @click="togglePlayPause"
                    />

                    <div class="audio-meta min-w-0 flex-1">
                        <p
                            class="audio-title text-ellipsis m-0"
                            :title="`${trackMeta.artist} — ${trackMeta.title}`"
                        >
                            {{ trackMeta.artist }} — {{ trackMeta.title }}
                        </p>
                    </div>

                    <div class="f faic g6">
                        <AppButton
                            variant="ghost"
                            size="sm"
                            icon-only
                            icon="audio-expand"
                            icon-size="16"
                            title="Развернуть"
                            @click="isCollapsed = false"
                        />
                        <AppButton
                            variant="ghost"
                            size="sm"
                            icon-only
                            icon="close-cross"
                            icon-size="14"
                            title="Закрыть"
                            @click="playerStore.close()"
                        />
                    </div>

                    <div class="collapsed-progress-bar" :style="{ width: `${progressPercent}%` }" />
                </div>

                <div
                    v-else
                    class="w-100 f fdc"
                    :class="
                        isInChat
                            ? 'chat-global-player-expanded-content'
                            : 'chat-global-player-floating-expanded-content g6'
                    "
                >
                    <AudioPlayerShell
                        :class="isInChat ? 'chat-global-player-head' : 'chat-global-player-row-top'"
                        global
                        :show-time="isInChat"
                        :title="`${trackMeta.artist} — ${trackMeta.title}`"
                        :current-time="playerStore.currentTime"
                        :duration="playerStore.duration"
                    >
                        <template #leading>
                            <AudioTransportControls
                                :is-playing="playerStore.isPlaying"
                                :has-previous="hasPrevTrack"
                                :has-next="hasNextTrack"
                                @previous="playPrevTrack"
                                @toggle="togglePlayPause"
                                @next="playNextTrack"
                            />
                        </template>
                        <template #trailing>
                            <div v-if="isInChat" class="audio-extra-controls f faic g6">
                                <AudioPlaybackOptions
                                    :repeat-mode="playerStore.repeatMode"
                                    :playback-rate="playerStore.playbackRate"
                                    :show-equalizer="playerStore.showEqualizer"
                                    compact-label
                                    @toggle-repeat="toggleRepeatMode"
                                    @set-speed="setSpeed"
                                    @toggle-equalizer="
                                        playerStore.showEqualizer = !playerStore.showEqualizer
                                    "
                                />
                                <div class="audio-volume-control f faic g6">
                                    <AppButton
                                        variant="ghost"
                                        size="sm"
                                        icon-only
                                        :icon="
                                            playerStore.volume > 0
                                                ? 'audio-volume-high'
                                                : 'audio-volume-mute'
                                        "
                                        icon-size="14"
                                        title="Громкость"
                                        @click="toggleMute"
                                    />
                                    <AppSlider
                                        id="global-audio-volume-inline"
                                        name="global_audio_volume_inline"
                                        :model-value="playerStore.volume"
                                        min="0"
                                        max="1"
                                        step="0.05"
                                        class="volume-range"
                                        aria-label="Громкость"
                                        @input="playerStore.setVolume($event.target.value)"
                                    />
                                </div>
                                <AppButton
                                    variant="ghost"
                                    size="sm"
                                    icon-only
                                    icon="close-cross"
                                    icon-size="14"
                                    title="Закрыть"
                                    @click="playerStore.close()"
                                />
                            </div>
                            <div v-else class="f faic g6">
                                <AppButton
                                    variant="ghost"
                                    size="sm"
                                    icon-only
                                    icon="audio-collapse"
                                    icon-size="16"
                                    title="Свернуть"
                                    @click="isCollapsed = true"
                                />
                                <AppButton
                                    variant="ghost"
                                    size="sm"
                                    icon-only
                                    icon="close-cross"
                                    icon-size="14"
                                    title="Закрыть"
                                    @click="playerStore.close()"
                                />
                            </div>
                        </template>
                        <template #progress>
                            <AudioTimeline
                                :id="
                                    isInChat
                                        ? 'global-audio-timeline-inline'
                                        : 'global-audio-timeline-floating'
                                "
                                :current-time="playerStore.currentTime"
                                :duration="playerStore.duration"
                                :progress="progressPercent"
                                @seek="onSeek"
                                @interaction-start="isSeeking = true"
                                @interaction-end="isSeeking = false"
                            />
                        </template>
                    </AudioPlayerShell>

                    <div v-if="!isInChat" class="chat-global-player-row-bottom f faic fjcsb g6">
                        <AudioPlaybackOptions
                            :repeat-mode="playerStore.repeatMode"
                            :playback-rate="playerStore.playbackRate"
                            :show-equalizer="playerStore.showEqualizer"
                            @toggle-repeat="toggleRepeatMode"
                            @set-speed="setSpeed"
                            @toggle-equalizer="
                                playerStore.showEqualizer = !playerStore.showEqualizer
                            "
                        />
                        <div class="f faic g6">
                            <div class="audio-volume-control f faic g6">
                                <AppButton
                                    variant="ghost"
                                    size="sm"
                                    icon-only
                                    :icon="
                                        playerStore.volume > 0
                                            ? 'audio-volume-high'
                                            : 'audio-volume-mute'
                                    "
                                    icon-size="14"
                                    title="Громкость"
                                    @click="toggleMute"
                                />
                                <AppSlider
                                    id="global-audio-volume-floating"
                                    name="global_audio_volume_floating"
                                    :model-value="playerStore.volume"
                                    min="0"
                                    max="1"
                                    step="0.05"
                                    class="volume-range"
                                    aria-label="Громкость"
                                    @input="playerStore.setVolume($event.target.value)"
                                />
                            </div>
                            <div class="audio-time">
                                {{ formatMediaTime(playerStore.currentTime) }} /
                                {{ formatMediaTime(playerStore.duration) }}
                            </div>
                        </div>
                    </div>

                    <transition name="move__bottom">
                        <div
                            v-if="playerStore.showEqualizer"
                            class="chat-global-player-eq-popover scrollbar scrollbar--hidden"
                        >
                            <ChatAudioEqualizerPanel />
                        </div>
                    </transition>
                </div>

                <audio
                    ref="audioRef"
                    :src="currentAudioSrc"
                    crossorigin="anonymous"
                    preload="metadata"
                    :loop="playerStore.repeatMode === 'one'"
                    @loadedmetadata="onLoadedMetadata"
                    @timeupdate="onTimeUpdate"
                    @play="onPlay"
                    @pause="onPause"
                    @ended="onEnded"
                    @error="onError"
                    @progress="syncGlobalAudioState"
                    @playing="syncGlobalAudioState"
                    @waiting="syncGlobalAudioState"
                    @stalled="syncGlobalAudioState"
                    @canplay="syncGlobalAudioState"
                    @canplaythrough="syncGlobalAudioState"
                    @loadeddata="syncGlobalAudioState"
                />
            </div>
        </transition>
    </teleport>
</template>
