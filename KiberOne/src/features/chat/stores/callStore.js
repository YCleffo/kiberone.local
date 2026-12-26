import { defineStore } from 'pinia'
import { ref, shallowRef } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig.js'
import { requestChatMedia } from '../lib/mediaPermissions.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useChatGlobalAudioStore } from './chatGlobalAudioStore.js'
import { useChatVoiceMessagesStore } from './modules/voiceMessagesStore.js'

const randomKey = () =>
    Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) =>
        byte.toString(16).padStart(2, '0')
    ).join('')
const options = { suppressErrorModal: true, skipUnauthorizedLogout: true, timeout: 8000 }
const terminal = ['ended', 'declined', 'missed']
const retryable = (error) => error.response
    ? [408, 502, 503, 504].includes(error.response.status)
    : Boolean(error.request || error._retryable || ['ERR_NETWORK', 'ECONNABORTED', 'ETIMEDOUT'].includes(error.code))
const MAX_ICE_BATCH = 24
const POLL_GRACE_MS = 25000
const errorText = (error) =>
    error?.response?.data?.error?.message || error?._normalizedMessage || error?.message || 'Не удалось выполнить звонок.'

export const useCallStore = defineStore('chatCalls', () => {
    const call = ref(null)
    const localStream = shallowRef(null)
    const remoteStream = shallowRef(null)
    const busy = ref(false)
    const status = ref('')
    const muted = ref(false)
    const cameraOff = ref(false)
    const client = randomKey()
    let active = false
    let sessionVersion = 0
    let timer = null
    let pollRequest = null
    let offlineTimer = null
    let connectionTimer = null
    let connection = null
    let cursor = 0
    let candidates = []
    let pendingIce = []
    let iceTimer = null
    let batchIce = false
    let sendingDescription = false
    let signalQueue = Promise.resolve()
    let lastPoll = 0
    let ending = false
    let restartAttempted = false
    let connectedAt = 0

    const report = (message) => useErrorModalStore().openErrorModal(message, 0)
    const stopMedia = (stream) => stream?.getTracks().forEach((track) => track.stop())
    function pausePlayback() {
        const player = useChatGlobalAudioStore()
        if (player.isPlaying) player.requestPause()
    }
    function monitorTrack(track) {
        track.addEventListener(
            'ended',
            () => {
                if (!localStream.value?.getTracks().includes(track)) return
                if (track.kind === 'video') {
                    cameraOff.value = true
                    report('Камера отключилась. Проверьте разрешение и включите её снова.')
                } else
                    void end('end', 'Микрофон отключился. Проверьте разрешение и повторите звонок.')
            },
            { once: true }
        )
    }
    const reset = () => {
        ++sessionVersion
        busy.value = false
        clearTimeout(connectionTimer)
        clearTimeout(offlineTimer)
        clearTimeout(iceTimer)
        pendingIce = []
        sendingDescription = false
        batchIce = false
        if (connection) {
            connection.onconnectionstatechange = null
            connection.oniceconnectionstatechange = null
            connection.onicecandidate = null
            connection.ontrack = null
            connection.close()
        }
        connection = null
        stopMedia(localStream.value)
        stopMedia(remoteStream.value)
        localStream.value = null
        remoteStream.value = null
        cursor = 0
        candidates = []
        signalQueue = Promise.resolve()
        restartAttempted = false
        connectedAt = 0
        muted.value = false
        cameraOff.value = false
        call.value = null
        status.value = ''
    }

    const post = async (id, operation, data = {}, requestOptions = options) => {
        const result = await api.post(
            apiConfig.chatCallAction,
            { call_id: id, operation, client, ...data },
            requestOptions
        )
        return result.data.data
    }

    async function end(operation = 'end', message = '') {
        if (ending) return
        ending = true
        const current = call.value
        cancelPoll()
        reset()
        if (message) report(message)
        try {
            if (current) await post(current.id, operation)
        } catch (error) {
            if (current && retryable(error)) {
                await post(current.id, operation).catch(() => {})
            }
        } finally {
            ending = false
            wakePolling()
        }
    }

    function sendSignal(kind, payload, extra = []) {
        const id = call.value?.id
        const version = sessionVersion
        const data = { kind, payload, signal_key: randomKey() }
        if (extra.length) data.candidates = extra.map(item => ({ payload: item, signal_key: randomKey() }))
        signalQueue = signalQueue
            .then(async () => {
                for (let attempt = 0; attempt < 3; attempt++) {
                    if (version !== sessionVersion || id !== call.value?.id) return
                    try {
                        const result = await post(id, 'signal', data)
                        if (version === sessionVersion && terminal.includes(result?.call?.state)) {
                            await apply(result)
                        }
                        return
                    } catch (error) {
                        if (!retryable(error) || attempt === 2) throw error
                        await new Promise(resolve => setTimeout(resolve, 750))
                    }
                }
            })
            .catch(error => {
                if (version === sessionVersion) void end('end', errorText(error))
            })
        return signalQueue
    }

    function flushIce() {
        clearTimeout(iceTimer)
        iceTimer = null
        if (sendingDescription) return
        while (pendingIce.length) {
            const [first, ...rest] = pendingIce.splice(0, batchIce ? MAX_ICE_BATCH : 1)
            void sendSignal('candidate', first, rest)
        }
    }

    async function sendDescription(peer, kind, restart = false) {
        sendingDescription = true
        const description = kind === 'offer'
            ? await peer.createOffer({ iceRestart: restart })
            : await peer.createAnswer()
        if (peer !== connection) return
        await peer.setLocalDescription(description)
        if (peer !== connection) return
        const queued = sendSignal(kind, peer.localDescription.toJSON())
        sendingDescription = false
        flushIce()
        await queued
    }

    function armConnectionTimeout(peer, delay) {
        clearTimeout(connectionTimer)
        connectionTimer = setTimeout(() => {
            if (connection !== peer) return
            updateConnection(peer)
            if (status.value !== 'На связи') {
                void end(
                    'end',
                    'Не удалось установить соединение. Проверьте интернет и повторите звонок.'
                )
            }
        }, delay)
    }

    function updateConnection(peer) {
        if (connection !== peer) return
        const state = peer.connectionState
        const ice = peer.iceConnectionState
        const failed = state === 'failed' || ice === 'failed'
        const disconnected = state === 'disconnected' || ice === 'disconnected'
        if (!failed && !disconnected && (state === 'connected' || (!state && ['connected', 'completed'].includes(ice)))) {
            clearTimeout(connectionTimer)
            connectedAt ||= Date.now()
            restartAttempted = false
            if (navigator.onLine !== false) status.value = 'На связи'
        } else if (disconnected || failed) {
            if (status.value !== 'Восстановление соединения…') {
                status.value = 'Восстановление соединения…'
                armConnectionTimeout(peer, 20000)
            }
            if (failed && call.value?.direction === 'outgoing' && !restartAttempted) {
                restartAttempted = true
                void sendDescription(peer, 'offer', true).catch(error => {
                    if (connection === peer) void end('end', errorText(error))
                })
            }
        }
    }

    async function setupPeer(iceServers) {
        if (connection || !localStream.value || !call.value?.owned) return
        const peer = new RTCPeerConnection({ iceServers })
        connection = peer
        status.value = 'Соединение…'
        localStream.value.getTracks().forEach((track) => peer.addTrack(track, localStream.value))
        peer.ontrack = (event) => {
            if (connection !== peer) return
            const stream = remoteStream.value ?? new MediaStream()
            if (!stream.getTracks().some(track => track.id === event.track.id)) {
                stream.addTrack(event.track)
                remoteStream.value = stream
            }
        }
        peer.onicecandidate = (event) => {
            if (connection !== peer || !event.candidate) return
            pendingIce.push(event.candidate.toJSON())
            if (pendingIce.length >= MAX_ICE_BATCH) flushIce()
            else if (!iceTimer) iceTimer = setTimeout(flushIce, 100)
        }
        peer.onconnectionstatechange = () => updateConnection(peer)
        peer.oniceconnectionstatechange = () => updateConnection(peer)
        armConnectionTimeout(peer, 40000)
        if (call.value.direction === 'outgoing') await sendDescription(peer, 'offer')
    }

    async function addCandidate(peer, candidate) {
        try {
            await peer.addIceCandidate(candidate)
        } catch (error) {
            // После перезапуска ICE в очереди могут остаться кандидаты прошлого соединения.
            if (error.name !== 'OperationError') throw error
        }
    }

    async function handleSignal(signal) {
        const peer = connection
        if (!peer) return
        if (signal.kind === 'candidate') {
            if (peer.remoteDescription) await addCandidate(peer, signal.payload)
            else candidates.push(signal.payload)
        } else {
            await peer.setRemoteDescription(signal.payload)
            if (peer !== connection) return
            for (const candidate of candidates) {
                await addCandidate(peer, candidate)
                if (peer !== connection) return
            }
            candidates = []
            if (signal.kind === 'offer') {
                await sendDescription(peer, 'answer')
            } else if (restartAttempted) {
                // При сохранении рабочего маршрута браузер может не прислать повторный connected.
                updateConnection(peer)
            }
        }
        if (peer === connection) cursor = signal.id
    }

    async function apply(data) {
        const next = data?.call
        if (!next) {
            if (call.value) reset()
            return
        }
        if (terminal.includes(next.state)) {
            const message =
                next.state === 'declined'
                    ? 'Звонок отклонён.'
                    : next.state === 'missed'
                      ? next.direction === 'incoming'
                          ? 'Пропущенный звонок.'
                          : 'Нет ответа.'
                      : 'Звонок завершён.'
            const hadCall = !!call.value
            reset()
            if (hadCall) useToastStore().addToast({ message })
            return
        }
        if (call.value && call.value.id !== next.id) reset()
        if (!call.value) {
            cursor = 0
            call.value = next
            status.value = next.direction === 'incoming' ? 'Входящий звонок' : 'Ожидание ответа…'
        } else call.value = { ...call.value, ...next }
        if (next.owned && !localStream.value) {
            await end()
            return
        }
        if (next.state === 'accepted' && next.owned) {
            batchIce = data.candidate_batch === true
            await setupPeer(data.ice_servers || [])
            for (const signal of data.signals || []) {
                if (signal.id > cursor && call.value?.id === next.id) await handleSignal(signal)
            }
        }
    }

    function wakePolling() {
        if (!active || pollRequest || ending || navigator.onLine === false) return
        clearTimeout(timer)
        timer = setTimeout(poll, 0)
    }

    async function poll() {
        if (!active || ending || pollRequest || navigator.onLine === false) return
        const request = new AbortController()
        pollRequest = request
        const version = sessionVersion
        try {
            const response = await api.get(apiConfig.chatCalls, {
                ...options,
                signal: request.signal,
                params: { client, call_id: call.value?.id || 0, after: cursor }
            })
            if (version !== sessionVersion || request.signal.aborted) return
            lastPoll = Date.now()
            const data = response.data.data
            // Пока пользователь выдаёт разрешения, проверяем, не завершился ли звонок.
            if (busy.value && !call.value?.owned && data?.call && !terminal.includes(data.call.state)) return
            await apply(data)
        } catch (error) {
            if (version !== sessionVersion || request.signal.aborted || !call.value) return
            if (retryable(error) && Date.now() - lastPoll <= POLL_GRACE_MS) return
            if (call.value.owned) await end('end', errorText(error))
            else {
                reset()
                report(errorText(error))
            }
        } finally {
            if (pollRequest === request) {
                pollRequest = null
                if (active && !ending && navigator.onLine !== false) {
                    const delay = call.value ? (connectedAt ? 2000 : 450) : document.hidden ? 12000 : 2500
                    timer = setTimeout(poll, delay + Math.random() * (call.value ? 50 : 500))
                }
            }
        }
    }

    function cancelPoll() {
        clearTimeout(timer)
        pollRequest?.abort()
        pollRequest = null
    }

    function onNetworkLost() {
        cancelPoll()
        if (!call.value) return
        status.value = 'Восстановление соединения…'
        clearTimeout(offlineTimer)
        offlineTimer = setTimeout(() => {
            if (call.value?.owned) void end('end', 'Соединение с сетью потеряно.')
            else reset()
        }, POLL_GRACE_MS)
    }

    function onNetworkRestored() {
        clearTimeout(offlineTimer)
        if (connection?.connectionState === 'connected') status.value = 'На связи'
        else if (call.value?.state === 'ringing') {
            status.value = call.value.direction === 'incoming' ? 'Входящий звонок' : 'Ожидание ответа…'
        }
        wakePolling()
    }

    function onVisibilityChange() {
        if (!document.hidden) wakePolling()
    }

    function onPageHide() {
        cancelPoll()
        const current = call.value
        reset()
        if (current?.owned) {
            void post(current.id, 'end', {}, {
                ...options,
                adapter: 'fetch',
                fetchOptions: { keepalive: true }
            }).catch(() => {})
        }
    }

    function startPolling() {
        if (active) return
        active = true
        lastPoll = Date.now()
        document.addEventListener('visibilitychange', onVisibilityChange)
        window.addEventListener('offline', onNetworkLost)
        window.addEventListener('online', onNetworkRestored)
        window.addEventListener('pagehide', onPageHide)
        window.addEventListener('pageshow', wakePolling)
        wakePolling()
    }

    function stopPolling() {
        active = false
        document.removeEventListener('visibilitychange', onVisibilityChange)
        window.removeEventListener('offline', onNetworkLost)
        window.removeEventListener('online', onNetworkRestored)
        window.removeEventListener('pagehide', onPageHide)
        window.removeEventListener('pageshow', wakePolling)
        onPageHide()
    }

    async function requestCall(send, version) {
        try {
            return await send()
        } catch (error) {
            if (version !== sessionVersion || !retryable(error)) throw error
            return send()
        }
    }

    async function start(chatId, kind) {
        if (busy.value || call.value || ending) return
        if (!window.RTCPeerConnection) {
            report('WebRTC недоступен в этом браузере.')
            return
        }
        pausePlayback()
        cancelPoll()
        busy.value = true
        const version = ++sessionVersion
        try {
            const stream = await requestChatMedia({ video: kind === 'video' })
            if (version !== sessionVersion) {
                stopMedia(stream)
                return
            }
            localStream.value = stream
            stream.getTracks().forEach(monitorTrack)
            const result = await requestCall(
                () => api.post(apiConfig.chatCalls, { chat_id: chatId, kind, client }, options),
                version
            )
            const data = result.data.data
            if (version !== sessionVersion) {
                if (data.call?.id) await post(data.call.id, 'end')
                return
            }
            lastPoll = Date.now()
            await apply(data)
        } catch (error) {
            if (version === sessionVersion) {
                if (call.value?.owned) await end('end', errorText(error))
                else {
                    reset()
                    report(errorText(error))
                }
            }
        } finally {
            if (version === sessionVersion) busy.value = false
            wakePolling()
        }
    }

    async function accept() {
        const incoming = call.value
        if (!incoming || busy.value || incoming.direction !== 'incoming' || incoming.state !== 'ringing') return
        if (!window.RTCPeerConnection) {
            report('WebRTC недоступен в этом браузере.')
            return
        }
        pausePlayback()
        const voice = useChatVoiceMessagesStore()
        if (voice.isRecordingVoice && !voice.isPausedVoice) voice.togglePause()
        busy.value = true
        const version = ++sessionVersion
        cancelPoll()
        wakePolling()
        try {
            const stream = await requestChatMedia({ video: incoming.kind === 'video' })
            if (version !== sessionVersion) {
                stopMedia(stream)
                return
            }
            localStream.value = stream
            stream.getTracks().forEach(monitorTrack)
            const result = await requestCall(() => post(incoming.id, 'accept'), version)
            if (version !== sessionVersion) {
                if (result.call?.owned && result.call.state === 'accepted') await post(incoming.id, 'end')
                return
            }
            cancelPoll()
            lastPoll = Date.now()
            await apply(result)
        } catch (error) {
            if (version === sessionVersion) {
                if (call.value?.owned) await end('end', errorText(error))
                else if (error.response?.status === 409) {
                    reset()
                    useToastStore().addToast({ message: 'На звонок ответили на другом устройстве.' })
                } else {
                    stopMedia(localStream.value)
                    localStream.value = null
                    report(errorText(error))
                }
            }
        } finally {
            if (version === sessionVersion) busy.value = false
            wakePolling()
        }
    }

    function toggleMicrophone() {
        if (!localStream.value) return
        muted.value = !muted.value
        localStream.value?.getAudioTracks().forEach((track) => {
            track.enabled = !muted.value
        })
    }

    async function toggleCamera() {
        if (!localStream.value || busy.value || call.value?.kind !== 'video') return
        const tracks = localStream.value.getVideoTracks()
        if (!cameraOff.value) {
            cameraOff.value = true
            tracks.forEach((track) => track.stop())
            return
        }
        busy.value = true
        const version = sessionVersion
        let media = null
        try {
            media = await requestChatMedia({ audio: false, video: true })
            if (version !== sessionVersion) {
                stopMedia(media)
                return
            }
            const track = media.getVideoTracks()[0]
            const sender = connection?.getSenders().find((item) => item.track?.kind === 'video')
            if (sender) await sender.replaceTrack(track)
            if (version !== sessionVersion) {
                stopMedia(media)
                return
            }
            tracks.forEach((old) => localStream.value.removeTrack(old))
            localStream.value.addTrack(track)
            monitorTrack(track)
            cameraOff.value = false
        } catch (error) {
            stopMedia(media)
            if (version === sessionVersion) report(errorText(error))
        } finally {
            if (version === sessionVersion) busy.value = false
        }
    }

    return {
        call,
        localStream,
        remoteStream,
        busy,
        status,
        muted,
        cameraOff,
        start,
        accept,
        end,
        toggleMicrophone,
        toggleCamera,
        startPolling,
        stopPolling,
        getConnectedAt: () => connectedAt
    }
})
