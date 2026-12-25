import { defineStore } from 'pinia'
import { ref } from 'vue'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { requestChatMedia } from '../../lib/mediaPermissions.js'

export const useChatVoiceMessagesStore = defineStore('chatVoiceMessagesStore', () => {
    const isRecordingVoice = ref(false)
    const isPausedVoice = ref(false)
    const recordingSeconds = ref(0)
    const isSubmittingVoice = ref(false)
    const isRequestingVoice = ref(false)
    let recorder = null
    let stream = null
    let timer = null
    let startedAt = 0
    let elapsed = 0
    let chunks = []
    let generation = 0
    let pendingStop = null

    const stopTracks = (media) => media?.getTracks().forEach((track) => track.stop())
    const updateTime = () => {
        recordingSeconds.value = Math.floor(
            (elapsed + (startedAt ? Date.now() - startedAt : 0)) / 1000
        )
    }
    function reset() {
        clearInterval(timer)
        stopTracks(stream)
        stream = null
        recorder = null
        chunks = []
        startedAt = 0
        elapsed = 0
        recordingSeconds.value = 0
        isRecordingVoice.value = false
        isPausedVoice.value = false
    }

    async function startRecording() {
        if (isRecordingVoice.value || isRequestingVoice.value || pendingStop) return false
        const version = ++generation
        isRequestingVoice.value = true
        try {
            if (typeof MediaRecorder === 'undefined')
                throw new Error('Запись голосовых сообщений недоступна в этом браузере.')
            const available = [
                'audio/webm;codecs=opus',
                'audio/ogg;codecs=opus',
                'audio/mp4',
                'audio/webm'
            ]
            const mimeType = available.find((type) => MediaRecorder.isTypeSupported?.(type))
            const media = await requestChatMedia()
            if (version !== generation) {
                stopTracks(media)
                return false
            }
            stream = media
            recorder = new MediaRecorder(media, mimeType ? { mimeType } : undefined)
            const current = recorder
            recorder.ondataavailable = (event) => {
                if (recorder === current && event.data?.size) chunks.push(event.data)
            }
            recorder.onstop = () => {
                if (recorder !== current) return
                cleanup()
                useErrorModalStore().openErrorModal(
                    'Запись прервана. Проверьте доступ к микрофону.',
                    0
                )
            }
            recorder.onerror = () => {
                if (version !== generation) return
                cleanup()
                useErrorModalStore().openErrorModal('Запись прервана. Проверьте микрофон.', 0)
            }
            recorder.start()
            startedAt = Date.now()
            isRecordingVoice.value = true
            timer = setInterval(updateTime, 250)
            return true
        } catch (error) {
            if (version === generation) {
                reset()
                useErrorModalStore().openErrorModal(error.message || 'Не удалось начать запись.', 0)
            }
            return false
        } finally {
            if (version === generation) isRequestingVoice.value = false
        }
    }

    function togglePause() {
        if (!recorder || pendingStop) return
        if (recorder.state === 'recording') {
            recorder.pause()
            elapsed += Date.now() - startedAt
            startedAt = 0
            isPausedVoice.value = true
        } else if (recorder.state === 'paused') {
            recorder.resume()
            startedAt = Date.now()
            isPausedVoice.value = false
        }
        updateTime()
    }

    function stopRecording(save = true) {
        if (pendingStop) return pendingStop
        if (!recorder) return Promise.resolve(null)
        const current = recorder
        const version = generation
        isSubmittingVoice.value = true
        pendingStop = new Promise((resolve) => {
            current.onstop = () => {
                if (recorder !== current) {
                    resolve(null)
                    return
                }
                const recorded = chunks
                const mime = current.mimeType || recorded[0]?.type || 'audio/webm'
                reset()
                if (!save || version !== generation || !recorded.length) {
                    resolve(null)
                    return
                }
                const extension = mime.includes('ogg')
                    ? 'ogg'
                    : mime.includes('mp4')
                      ? 'm4a'
                      : 'webm'
                resolve(
                    new File(recorded, `Голосовое сообщение.${extension}`, {
                        type: mime,
                        lastModified: Date.now()
                    })
                )
            }
            try {
                if (current.state !== 'inactive') current.stop()
                else {
                    reset()
                    resolve(null)
                }
            } catch {
                reset()
                resolve(null)
            }
        }).finally(() => {
            pendingStop = null
            isSubmittingVoice.value = false
        })
        return pendingStop
    }

    async function cancelRecording() {
        ++generation
        await stopRecording(false)
        isRequestingVoice.value = false
    }

    function cleanup() {
        ++generation
        if (recorder && recorder.state !== 'inactive') {
            try {
                recorder.stop()
            } catch {
                /* Device already stopped. */
            }
        }
        reset()
        isRequestingVoice.value = false
        isSubmittingVoice.value = false
    }

    return {
        isRecordingVoice,
        isPausedVoice,
        recordingSeconds,
        isSubmittingVoice,
        isRequestingVoice,
        startRecording,
        togglePause,
        stopRecording,
        cancelRecording,
        cleanup
    }
})
