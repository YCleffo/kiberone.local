import { defineStore } from 'pinia'
import { ref, shallowRef, watch } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig.js'
import { requestChatMedia } from '../lib/mediaPermissions.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useChatVoiceMessagesStore } from './modules/voiceMessagesStore.js'

const randomKey = () =>
    Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) =>
        byte.toString(16).padStart(2, '0')
    ).join('')
const options = { suppressErrorModal: true, skipUnauthorizedLogout: true, timeout: 8000 }
const terminal = ['ended', 'declined', 'missed']
const errorText = (error) =>
    error?.response?.data?.error?.message || error?.message || 'Не удалось выполнить звонок.'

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
    let pollGeneration = 0
    let sessionVersion = 0
    let timer = null
    let resumePolling = null
    let connectionTimer = null
    let connection = null
    let cursor = 0
    let candidates = []
    let signalQueue = Promise.resolve()
    let lastPoll = 0
    let ending = false
    let restartAttempted = false
    let polling = false
    let connectedAt = 0

    const report = (message) => useErrorModalStore().openErrorModal(message, 0)
    const stopMedia = (stream) => stream?.getTracks().forEach((track) => track.stop())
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
        clearTimeout(connectionTimer)
        if (connection) {
            connection.onconnectionstatechange = null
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

    const post = async (id, operation, data = {}) => {
        const result = await api.post(
            apiConfig.chatCallAction,
            { call_id: id, operation, client, ...data },
            options
        )
        return result.data.data
    }

    async function end(operation = 'end', message = '') {
        if (ending) return
        ending = true
        const current = call.value
        ++sessionVersion
        reset()
        if (message) report(message)
        try {
            if (current) await post(current.id, operation)
        } catch {
            // The server expires abandoned calls even when the network is unavailable.
        } finally {
            ending = false
        }
    }

    function sendSignal(kind, payload) {
        const id = call.value?.id
        const version = sessionVersion
        const key = randomKey()
        signalQueue = signalQueue
            .then(async () => {
                if (id !== call.value?.id || version !== sessionVersion) return
                for (let attempt = 0; attempt < 3; attempt++) {
                    try {
                        await post(id, 'signal', { kind, payload, signal_key: key })
                        return
                    } catch (error) {
                        if (error.response || attempt === 2) throw error
                        await new Promise((resolve) => setTimeout(resolve, 750))
                    }
                }
            })
            .catch((error) => {
                if (version === sessionVersion && call.value?.id === id)
                    void end('end', errorText(error))
            })
        return signalQueue
    }

    async function offer(peer, restart = false) {
        const description = await peer.createOffer(restart ? { iceRestart: true } : undefined)
        await peer.setLocalDescription(description)
        await sendSignal('offer', peer.localDescription.toJSON())
    }

    function armConnectionTimeout(peer, delay) {
        clearTimeout(connectionTimer)
        connectionTimer = setTimeout(() => {
            if (connection === peer && peer.connectionState !== 'connected') {
                void end(
                    'end',
                    'Не удалось установить соединение. Проверьте сеть и доступность TURN-сервера.'
                )
            }
        }, delay)
    }

    async function setupPeer(iceServers) {
        if (connection || !localStream.value || !call.value?.owned) return
        const peer = new RTCPeerConnection({ iceServers })
        connection = peer
        status.value = 'Соединение…'
        remoteStream.value = new MediaStream()
        localStream.value.getTracks().forEach((track) => peer.addTrack(track, localStream.value))
        peer.ontrack = (event) => {
            if (connection !== peer) return
            if (!remoteStream.value.getTracks().some((track) => track.id === event.track.id))
                remoteStream.value.addTrack(event.track)
        }
        peer.onicecandidate = (event) => {
            if (connection === peer && event.candidate)
                void sendSignal('candidate', event.candidate.toJSON())
        }
        peer.onconnectionstatechange = () => {
            if (connection !== peer) return
            if (peer.connectionState === 'connected') {
                clearTimeout(connectionTimer)
                connectedAt ||= Date.now()
                status.value = 'На связи'
            } else if (['disconnected', 'failed'].includes(peer.connectionState)) {
                status.value = 'Восстановление соединения…'
                armConnectionTimeout(peer, 20000)
                if (
                    peer.connectionState === 'failed' &&
                    call.value?.direction === 'outgoing' &&
                    !restartAttempted
                ) {
                    restartAttempted = true
                    void offer(peer, true).catch((error) => end('end', errorText(error)))
                }
            }
        }
        armConnectionTimeout(peer, 40000)
        if (call.value.direction === 'outgoing') await offer(peer)
    }

    async function handleSignal(signal) {
        const peer = connection
        if (!peer) return
        if (signal.kind === 'candidate') {
            if (peer.remoteDescription) await peer.addIceCandidate(signal.payload)
            else candidates.push(signal.payload)
        } else {
            await peer.setRemoteDescription(signal.payload)
            for (const candidate of candidates) await peer.addIceCandidate(candidate)
            candidates = []
            if (signal.kind === 'offer') {
                await peer.setLocalDescription(await peer.createAnswer())
                await sendSignal('answer', peer.localDescription.toJSON())
            }
        }
        cursor = signal.id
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
            if (hadCall) report(message)
            return
        }
        if (!call.value || call.value.id !== next.id) {
            cursor = 0
            call.value = next
            status.value = next.direction === 'incoming' ? 'Входящий звонок' : 'Ожидание ответа…'
            // A reloaded outgoing tab has no local stream and cannot resume the old call.
            if (next.owned && !localStream.value) {
                await end()
                return
            }
        } else call.value = next
        if (next.state === 'accepted' && next.owned) {
            if (!localStream.value) {
                await end()
                return
            }
            await setupPeer(data.ice_servers || [])
            for (const signal of data.signals || []) {
                if (signal.id > cursor && call.value?.id === next.id) await handleSignal(signal)
            }
        }
    }

    async function poll() {
        if (!active || busy.value || ending || polling || navigator.onLine === false) return
        polling = true
        const version = sessionVersion
        try {
            const response = await api.get(apiConfig.chatCalls, {
                ...options,
                params: { client, call_id: call.value?.id || 0, after: cursor }
            })
            if (!active || version !== sessionVersion || busy.value) return
            lastPoll = Date.now()
            try {
                await apply(response.data.data)
            } catch (error) {
                await end('end', errorText(error))
            }
        } catch (error) {
            if (version !== sessionVersion || !call.value) return
            if (error.response || Date.now() - lastPoll > 25000) await end('end', errorText(error))
        } finally {
            polling = false
        }
    }

    function startPolling() {
        if (active) return
        active = true
        const generation = ++pollGeneration
        lastPoll = Date.now()
        const tick = async () => {
            timer = null
            await poll()
            if (active && generation === pollGeneration) {
                const delay = call.value ? (connectedAt ? 2000 : 700) : document.hidden ? 15000 : 6000
                timer = setTimeout(tick, delay + Math.random() * (call.value ? 100 : 1500))
            }
        }
        resumePolling = () => {
            if (timer === null || document.hidden || navigator.onLine === false) return
            clearTimeout(timer)
            void tick()
        }
        document.addEventListener('visibilitychange', resumePolling)
        window.addEventListener('online', resumePolling)
        void tick()
    }

    function stopPolling() {
        active = false
        ++pollGeneration
        clearTimeout(timer)
        timer = null
        if (resumePolling) {
            document.removeEventListener('visibilitychange', resumePolling)
            window.removeEventListener('online', resumePolling)
            resumePolling = null
        }
        const current = call.value
        if (current?.owned) void post(current.id, 'end').catch(() => {})
        ++sessionVersion
        reset()
    }

    watch(() => call.value?.id, () => resumePolling?.())

    async function start(chatId, kind) {
        if (busy.value || call.value || ending) return
        if (!window.RTCPeerConnection) {
            report('WebRTC недоступен в этом браузере.')
            return
        }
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
            const result = await api.post(
                apiConfig.chatCalls,
                { chat_id: chatId, kind, client },
                options
            )
            if (version !== sessionVersion) {
                const id = result.data.data.call?.id
                if (id) await post(id, 'end')
                return
            }
            await apply(result.data.data)
        } catch (error) {
            if (version === sessionVersion) {
                reset()
                report(errorText(error))
            }
        } finally {
            busy.value = false
        }
    }

    async function accept() {
        const incoming = call.value
        if (!incoming || busy.value || incoming.state !== 'ringing') return
        if (!window.RTCPeerConnection) {
            report('WebRTC недоступен в этом браузере.')
            return
        }
        const voice = useChatVoiceMessagesStore()
        if (voice.isRecordingVoice && !voice.isPausedVoice) voice.togglePause()
        busy.value = true
        const version = ++sessionVersion
        try {
            const stream = await requestChatMedia({ video: incoming.kind === 'video' })
            if (version !== sessionVersion) {
                stopMedia(stream)
                return
            }
            localStream.value = stream
            stream.getTracks().forEach(monitorTrack)
            const result = await post(incoming.id, 'accept')
            if (version !== sessionVersion) {
                await post(incoming.id, 'end')
                return
            }
            await apply(result)
        } catch (error) {
            if (version === sessionVersion) {
                stopMedia(localStream.value)
                localStream.value = null
                report(errorText(error))
            }
        } finally {
            busy.value = false
        }
    }

    function toggleMicrophone() {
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
            busy.value = false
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
