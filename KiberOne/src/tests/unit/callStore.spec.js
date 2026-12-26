import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useCallStore } from '@/features/chat/stores/callStore.js'
import api from '@/shared/lib/http/axios.js'
import { requestChatMedia } from '@/features/chat/lib/mediaPermissions.js'

vi.mock('@/shared/lib/http/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('@/features/chat/lib/mediaPermissions.js', () => ({ requestChatMedia: vi.fn() }))
vi.mock('@/features/chat/stores/chatGlobalAudioStore.js', () => ({ useChatGlobalAudioStore: () => ({}) }))
vi.mock('@/features/chat/stores/modules/voiceMessagesStore.js', () => ({ useChatVoiceMessagesStore: () => ({}) }))

const ringing = { id: 8, chat_id: 3, direction: 'incoming', state: 'ringing', kind: 'audio', owned: false }
const response = (call, signals = []) => ({ data: { data: { call, signals, candidate_batch: true } } })
const track = () => Object.assign(new EventTarget(), { kind: 'audio', stop: vi.fn() })
const media = audio => ({ getTracks: () => [audio], getAudioTracks: () => [audio] })

describe('Жизненный цикл звонка', () => {
    let calls
    let audio

    beforeEach(() => {
        vi.useFakeTimers()
        vi.resetAllMocks()
        setActivePinia(createPinia())
        audio = track()
        requestChatMedia.mockResolvedValue(media(audio))
        api.get.mockResolvedValue(response(ringing))
        api.post.mockResolvedValue(response({ ...ringing, state: 'accepted', owned: true }))
        vi.stubGlobal('RTCPeerConnection', class {
            addTrack = vi.fn()
            close = vi.fn()
        })
        calls = useCallStore()
    })

    afterEach(() => {
        calls.stopPolling()
        vi.unstubAllGlobals()
        vi.useRealTimers()
    })

    it('освобождает микрофон, если собеседник положил трубку во время запроса разрешения', async () => {
        calls.startPolling()
        await vi.advanceTimersByTimeAsync(0)
        let grant
        requestChatMedia.mockReturnValueOnce(new Promise(resolve => { grant = resolve }))
        const accepting = calls.accept()
        api.get.mockResolvedValueOnce(response({ ...ringing, state: 'ended' }))
        await vi.advanceTimersByTimeAsync(0)
        expect(calls.call).toBeNull()
        expect(calls.busy).toBe(false)
        grant(media(audio))
        await accepting
        expect(audio.stop).toHaveBeenCalledOnce()
        expect(api.post).not.toHaveBeenCalled()
    })

    it('останавливает устройства при ответе с другой вкладки', async () => {
        calls.call = ringing
        api.post.mockRejectedValueOnce({ response: { status: 409 } })
        await calls.accept()
        expect(calls.call).toBeNull()
        expect(calls.localStream).toBeNull()
        expect(audio.stop).toHaveBeenCalledOnce()
    })

    it('повторяет потерянный ответ с тем же идентификатором и завершает звонок при уходе со страницы', async () => {
        calls.call = ringing
        calls.startPolling()
        api.post.mockRejectedValueOnce({ code: 'ERR_NETWORK' })
        await calls.accept()
        expect(api.post.mock.calls[0][1]).toEqual(api.post.mock.calls[1][1])
        expect(calls.call.state).toBe('accepted')
        window.dispatchEvent(new Event('pagehide'))
        expect(calls.call).toBeNull()
        expect(audio.stop).toHaveBeenCalledOnce()
        expect(api.post.mock.calls.at(-1)[1]).toMatchObject({ operation: 'end', call_id: ringing.id })
        expect(api.post.mock.calls.at(-1)[2].fetchOptions.keepalive).toBe(true)
    })

    it('восстанавливает статус после ответа на ICE-перезапуск без повторного события connected', async () => {
        const outgoing = { ...ringing, direction: 'outgoing', owned: true }
        const accepted = { ...outgoing, state: 'accepted' }
        let peer
        vi.stubGlobal('RTCPeerConnection', class {
            constructor() { peer = this }
            addTrack = vi.fn()
            close = vi.fn()
            createOffer = vi.fn(async () => ({ type: 'offer', sdp: 'v=0' }))
            setLocalDescription = async description => {
                this.localDescription = { toJSON: () => description }
            }
            setRemoteDescription = vi.fn()
        })
        api.post.mockResolvedValueOnce(response(outgoing))
        api.get.mockResolvedValue(response(accepted))
        calls.startPolling()
        await calls.start(3, 'audio')
        await vi.advanceTimersByTimeAsync(0)
        peer.connectionState = 'connected'
        peer.onconnectionstatechange()
        peer.connectionState = 'failed'
        peer.onconnectionstatechange()
        await vi.advanceTimersByTimeAsync(0)
        expect(peer.createOffer).toHaveBeenLastCalledWith({ iceRestart: true })
        expect(calls.status).toBe('Восстановление соединения…')
        peer.connectionState = 'connected'
        api.get.mockResolvedValueOnce(response(accepted, [
            { id: 1, kind: 'answer', payload: { type: 'answer', sdp: 'v=0' } }
        ]))
        await vi.advanceTimersByTimeAsync(2100)
        expect(calls.status).toBe('На связи')
        expect(audio.stop).not.toHaveBeenCalled()
    })

    it('не оставляет открытый микрофон при длительном отсутствии сети', async () => {
        calls.call = ringing
        calls.startPolling()
        await calls.accept()
        window.dispatchEvent(new Event('offline'))
        await vi.advanceTimersByTimeAsync(25000)
        expect(calls.call).toBeNull()
        expect(audio.stop).toHaveBeenCalledOnce()
    })
})
