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
vi.mock('@/app/stores/interface/errorModalStore.js', () => ({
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
    it('does not rebuild the reverb impulse for volume changes and debounces reverb edits', async () => {
        setActivePinia(createPinia())
        const peaks = vi.fn((channels, length) => ({
            getChannelData: () => new Float32Array(length)
        }))
        const gains = []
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
            createDynamicsCompressor() { return node() }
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
})
