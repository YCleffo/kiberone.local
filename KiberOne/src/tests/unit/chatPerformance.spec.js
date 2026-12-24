import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMessageVisibility } from '@/features/chat/lib/messageVisibility.js'
import { createBackgroundFrameLoop } from '@/shared/ui/background/backgroundFrameLoop.js'
import { loadVoiceWaveform } from '@/features/chat/lib/voiceWaveform.js'
import { loadEmojiIndex } from '@/features/chat/lib/emojiIndex.js'
import allData from '@/vendor/emoji-mart/data/all.json'

afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
})

describe('chat and background performance', () => {
    it('observes only mounted message nodes and disconnects on chat change', () => {
        const observers = []
        let chatId = 1
        vi.stubGlobal('IntersectionObserver', class {
            constructor(callback) {
                this.callback = callback
                this.observe = vi.fn()
                this.unobserve = vi.fn()
                this.disconnect = vi.fn()
                observers.push(this)
            }
        })
        const root = document.createElement('div')
        const onVisible = vi.fn()
        const first = document.createElement('div')
        first.dataset.messageId = '10'
        const second = document.createElement('div')
        second.dataset.messageId = '11'
        const visibility = createMessageVisibility({ getRoot: () => root, getChatId: () => chatId, onVisible })
        visibility.directive.mounted(first)
        visibility.refresh()
        const original = observers[0]
        visibility.directive.mounted(second)
        expect(observers).toHaveLength(1)
        expect(original.observe.mock.calls).toEqual([[first], [second]])
        original.callback([{ isIntersecting: true, target: second }])
        expect(onVisible).toHaveBeenCalledWith(11)
        visibility.directive.unmounted(first)
        expect(original.unobserve).toHaveBeenCalledWith(first)
        chatId = 2
        visibility.refresh()
        expect(original.disconnect).toHaveBeenCalledOnce()
        original.callback([{ isIntersecting: true, target: second }])
        expect(onVisible).toHaveBeenCalledTimes(1)
        expect(observers[1].observe.mock.calls).toEqual([[second]])
        visibility.disconnect()
    })

    it('coalesces animation frames and draws a static frame in reduced motion', () => {
        let visible = true
        let animate = true
        let id = 0
        const callbacks = new Map()
        vi.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => {
            callbacks.set(++id, callback)
            return id
        })
        vi.spyOn(window, 'cancelAnimationFrame').mockImplementation((frame) => callbacks.delete(frame))
        const runFrame = () => {
            const [frame, callback] = callbacks.entries().next().value
            callbacks.delete(frame)
            callback(42)
        }
        const render = vi.fn()
        const loop = createBackgroundFrameLoop(render, () => visible, () => animate)
        loop.request()
        loop.request()
        expect(callbacks.size).toBe(1)
        runFrame()
        expect(render).toHaveBeenCalledTimes(1)
        expect(callbacks.size).toBe(1)
        visible = false
        loop.stop()
        loop.request()
        expect(callbacks.size).toBe(0)
        visible = true
        animate = false
        loop.request()
        runFrame()
        expect(render).toHaveBeenCalledTimes(2)
        expect(callbacks.size).toBe(0)
    })

    it('limits concurrent waveform decodes, skips cancelled jobs and reuses peaks', async () => {
        const close = vi.fn().mockResolvedValue(undefined)
        const decode = vi.fn()
        const fetches = []
        vi.stubGlobal('fetch', vi.fn((url) => new Promise((resolve) => { fetches.push({ url, resolve }) })))
        vi.stubGlobal('AudioContext', class {
            decodeAudioData(bytes) { return decode(bytes) }
            close() { return close() }
        })
        decode.mockResolvedValue({ duration: 2 })
        const extract = vi.fn(() => [0.25, 0.75])
        const controller = new AbortController()
        const a = loadVoiceWaveform('/a.ogg', new AbortController().signal, extract)
        const b = loadVoiceWaveform('/b.ogg', new AbortController().signal, extract)
        const c = loadVoiceWaveform('/c.ogg', controller.signal, extract)
        expect(fetches.map(({ url }) => url)).toEqual(['/a.ogg', '/b.ogg'])
        controller.abort()
        expect(await c).toBeNull()
        for (const { resolve } of fetches) resolve({ ok: true, arrayBuffer: async () => new ArrayBuffer(4) })
        expect(await Promise.all([a, b])).toEqual([
            { peaks: [0.25, 0.75], duration: 2 },
            { peaks: [0.25, 0.75], duration: 2 }
        ])
        expect(close).toHaveBeenCalledTimes(2)
        expect(await loadVoiceWaveform('/a.ogg', new AbortController().signal, extract)).toEqual({
            peaks: [0.25, 0.75],
            duration: 2
        })
        expect(fetches).toHaveLength(2)
    })

    it('loads the separate emoji data once and allows retry after error', async () => {
        const fetch = vi.fn().mockResolvedValueOnce({ ok: false })
            .mockResolvedValueOnce({ ok: true, json: async () => allData })
        vi.stubGlobal('fetch', fetch)
        await expect(loadEmojiIndex()).rejects.toThrow()
        const [first, second] = await Promise.all([loadEmojiIndex(), loadEmojiIndex()])
        expect(first).toBe(second)
        expect(first.emoji('pizza')).toBeTruthy()
        expect(fetch).toHaveBeenCalledTimes(2)
    })
})
