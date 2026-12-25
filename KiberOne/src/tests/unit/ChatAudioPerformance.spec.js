import { mount, flushPromises } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import GlobalChatAudioPlayer from '@/features/chat/components/GlobalChatAudioPlayer.vue'
import ChatVoiceMessage from '@/features/chat/components/ChatVoiceMessage.vue'
import { useChatGlobalAudioStore } from '@/features/chat/stores/chatGlobalAudioStore.js'
import { loadVoiceWaveform } from '@/features/chat/lib/voiceWaveform.js'

vi.mock('@/features/student/public/user.js', () => ({
    useUserStore: () => ({ user: { settings: {} }, saveSettings: vi.fn() })
}))
vi.mock('@/features/chat/stores/chatStore.js', () => ({
    useChatStore: () => ({ messages: [] })
}))
vi.mock('@/shared/stores/interface/errorModalStore.js', () => ({
    useErrorModalStore: () => ({ openErrorModal: vi.fn() })
}))
vi.mock('@/features/chat/lib/voiceWaveform.js', () => ({ loadVoiceWaveform: vi.fn() }))

let wrapper
afterEach(() => {
    wrapper?.unmount()
    wrapper = null
    vi.useRealTimers()
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
    vi.clearAllMocks()
})

describe('chat audio performance', () => {
    it('closes the voice player when playback ends even with music repeat enabled', async () => {
        setActivePinia(createPinia())
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {})
        vi.spyOn(HTMLMediaElement.prototype, 'play').mockResolvedValue(undefined)
        vi.spyOn(HTMLMediaElement.prototype, 'pause').mockImplementation(() => {})
        wrapper = mount(GlobalChatAudioPlayer, { global: { stubs: { Teleport: true } } })
        const player = useChatGlobalAudioStore()
        player.repeatMode = 'one'
        player.playTrack({ id: 'voice:fixture', src: '/voice.ogg', duration: 4 })
        await flushPromises()

        const audio = wrapper.get('audio')
        expect(audio.element.loop).toBe(false)
        await audio.trigger('ended')
        expect(player.isVisible).toBe(false)
        expect(player.isPlaying).toBe(false)
        expect(player.repeatMode).toBe('one')
    })

    it('persists drawn bands and independent audio controls, including advanced compressor settings', async () => {
        vi.useFakeTimers()
        const storage = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {})
        setActivePinia(createPinia())
        const player = useChatGlobalAudioStore()
        player.setPlaybackRate(1.5)
        player.setPitchSemitone(3)
        player.setReverbEnabled(true)
        player.setReverbDecay(4)
        player.setEqBands([7, -3, 5])
        player.setEqAdvanced(true)
        player.setCompressorSetting('threshold', -18)
        player.setCompressorSetting('ratio', 4)
        player.setEqNormalizationTargetMin(-25)
        player.setEqNormalizationTargetMax(-3)
        player.setEqPreamp(-25)
        await player.persistEqToBackend()

        const snapshot = JSON.parse(storage.mock.calls.at(-1)[1])
        setActivePinia(createPinia())
        const restored = useChatGlobalAudioStore()
        restored.initFromUserSettings({ chatAudioEqualizer: snapshot })
        expect(restored.eqBandGains.slice(0, 3)).toEqual([7, -3, 5])
        expect(restored.playbackRate).toBe(1.5)
        expect(restored.pitchSemitone).toBe(3)
        expect(restored.reverbEnabled).toBe(true)
        expect(restored.reverbDecay).toBe(4)
        expect(restored.eqAdvanced).toBe(true)
        expect(restored.compressorSettings).toMatchObject({ threshold: -18, ratio: 4 })
        expect(restored.eqNormalizationTargetMinDb).toBe(-25)
        expect(restored.eqNormalizationTargetMaxDb).toBe(-3)
        expect(restored.eqPreampDb).toBe(-25)

        restored.resetEqBands()
        expect(restored.eqBandGains.every((gain) => gain === 0)).toBe(true)
        expect(restored.playbackRate).toBe(1.5)
        expect(restored.reverbDecay).toBe(4)
        expect(restored.compressorSettings.ratio).toBe(4)
    })

    it('does not rebuild the reverb impulse for volume changes and debounces reverb edits', async () => {
        setActivePinia(createPinia())
        const peaks = vi.fn((channels, length) => ({
            getChannelData: () => new Float32Array(length)
        }))
        const gains = []
        let dynamics
        const param = () => ({ value: 0 })
        const node = () => ({
            connect: vi.fn(), disconnect: vi.fn(),
            gain: param(), frequency: param(), Q: param(),
            threshold: param(), knee: param(), ratio: param(), attack: param(), release: param()
        })
        vi.stubGlobal('AudioContext', class {
            sampleRate = 20
            state = 'running'
            destination = {}
            createMediaElementSource() { return node() }
            createGain() { const gain = node(); gains.push(gain); return gain }
            createBiquadFilter() { return node() }
            createDynamicsCompressor() { dynamics = node(); return dynamics }
            createConvolver() { return node() }
            createAnalyser() { return node() }
            createBuffer(...args) { return peaks(...args) }
            close() { return Promise.resolve() }
        })
        vi.spyOn(HTMLMediaElement.prototype, 'play').mockResolvedValue(undefined)
        vi.spyOn(HTMLMediaElement.prototype, 'pause').mockImplementation(() => {})
        wrapper = mount(GlobalChatAudioPlayer, { global: { stubs: { Teleport: true } } })
        const player = useChatGlobalAudioStore()
        player.playTrack({ id: 'performance-track', src: '/test.mp3' })
        await flushPromises()
        expect(peaks).toHaveBeenCalledTimes(1)
        const master = gains.at(-1)
        expect(master.gain.value).toBe(1)
        player.setCompressorSetting('threshold', -18)
        player.setCompressorSetting('ratio', 4)
        player.setCompressorSetting('attack', 15)
        await nextTick()
        expect(dynamics.threshold.value).toBe(-18)
        expect(dynamics.ratio.value).toBe(4)
        expect(dynamics.attack.value).toBe(0.015)

        vi.useFakeTimers()
        player.volume = 0.4
        await nextTick()
        expect(master.gain.value).toBe(0.4)
        expect(peaks).toHaveBeenCalledTimes(1)
        player.reverbDecay = 3
        await nextTick()
        await vi.advanceTimersByTimeAsync(80)
        player.reverbDecay = 4
        await nextTick()
        await vi.advanceTimersByTimeAsync(80)
        expect(peaks).toHaveBeenCalledTimes(1)
        await vi.advanceTimersByTimeAsync(70)
        expect(peaks).toHaveBeenCalledTimes(2)
        player.reverbDecay = 5
        await nextTick()
        wrapper.unmount()
        wrapper = null
        await vi.advanceTimersByTimeAsync(200)
        expect(peaks).toHaveBeenCalledTimes(2)
    })

    it('defers voice waveform loading until visible and cancels an offscreen source', async () => {
        setActivePinia(createPinia())
        let observerCallback
        vi.stubGlobal('IntersectionObserver', class {
            constructor(callback) { observerCallback = callback }
            observe() {}
            disconnect() {}
        })
        vi.stubGlobal('ResizeObserver', class {
            observe() {}
            disconnect() {}
        })
        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(null)
        vi.mocked(loadVoiceWaveform).mockImplementation(() => new Promise(() => {}))
        wrapper = mount(ChatVoiceMessage, { props: { src: '/voice-1.ogg' } })
        expect(loadVoiceWaveform).not.toHaveBeenCalled()
        observerCallback([{ isIntersecting: true }])
        expect(loadVoiceWaveform).toHaveBeenCalledTimes(1)
        const signal = vi.mocked(loadVoiceWaveform).mock.calls[0][1]
        observerCallback([{ isIntersecting: false }])
        expect(signal.aborted).toBe(true)
        await wrapper.setProps({ src: '/voice-2.ogg' })
        expect(loadVoiceWaveform).toHaveBeenCalledTimes(1)
        observerCallback([{ isIntersecting: true }])
        expect(loadVoiceWaveform).toHaveBeenCalledTimes(2)
        const secondSignal = vi.mocked(loadVoiceWaveform).mock.calls[1][1]
        wrapper.unmount()
        wrapper = null
        expect(secondSignal.aborted).toBe(true)
    })

    it('seeks the actual audio element after metadata loads and during subsequent scrubbing', async () => {
        setActivePinia(createPinia())
        let readyState = 0
        vi.spyOn(HTMLMediaElement.prototype, 'readyState', 'get').mockImplementation(() => readyState)
        vi.spyOn(HTMLMediaElement.prototype, 'duration', 'get').mockReturnValue(16)
        wrapper = mount(GlobalChatAudioPlayer, { global: { stubs: { Teleport: true } } })
        const player = useChatGlobalAudioStore()
        const track = { id: 'voice-seek', src: '/voice.ogg', duration: 16 }

        player.requestSeekFraction(0.25, track)
        await flushPromises()
        expect(player.seekRequest?.fraction).toBe(0.25)
        const audio = wrapper.find('audio')
        readyState = 4
        await audio.trigger('loadedmetadata')
        expect(audio.element.currentTime).toBe(4)
        expect(player.currentTime).toBe(4)
        expect(player.seekRequest).toBeNull()

        player.requestSeekFraction(0.75, track)
        await nextTick()
        expect(audio.element.currentTime).toBe(12)
        expect(player.currentTime).toBe(12)
        expect(player.isPlaying).toBe(false)
    })
})
