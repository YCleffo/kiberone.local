import { defineStore } from 'pinia'
import { ref } from 'vue'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import schoolConsole from '@/shared/lib/schoolConsole.js'

export const useChatVoiceMessagesStore = defineStore('chatVoiceMessagesStore', () => {
    const isRecordingVoice = ref(false)
    const recordingSeconds = ref(0)
    const isSubmittingVoice = ref(false)

    let voiceRecorder = null
    let voiceStream = null
    let voiceChunks = []
    let voiceStartedAt = 0
    let voiceTimer = null

    const getVoiceMimeType = () => {
        if (typeof MediaRecorder === 'undefined') return ''
        const candidates = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus']
        return candidates.find((type) => MediaRecorder.isTypeSupported?.(type)) || ''
    }

    const stopVoiceStream = () => {
        if (voiceStream) {
            voiceStream.getTracks().forEach((track) => track.stop())
            voiceStream = null
        }
    }

    const resetVoiceRecording = () => {
        isRecordingVoice.value = false
        recordingSeconds.value = 0
        voiceStartedAt = 0
        if (voiceTimer) {
            window.clearInterval(voiceTimer)
            voiceTimer = null
        }
    }

    const startRecording = async () => {
        const errorModalStore = useErrorModalStore()
        if (typeof MediaRecorder === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
            errorModalStore.openErrorModal('Запись голосовых сообщений недоступна в этом браузере.')
            return false
        }

        try {
            const mimeType = getVoiceMimeType()
            voiceStream = await navigator.mediaDevices.getUserMedia({ audio: true })
            voiceRecorder = new MediaRecorder(voiceStream, mimeType ? { mimeType } : undefined)
            voiceChunks = []
            voiceStartedAt = Date.now()
            recordingSeconds.value = 0
            isRecordingVoice.value = true

            voiceRecorder.ondataavailable = (event) => {
                if (event.data?.size) {
                    voiceChunks.push(event.data)
                }
            }

            voiceRecorder.start()
            voiceTimer = window.setInterval(() => {
                recordingSeconds.value = Math.floor((Date.now() - voiceStartedAt) / 1000)
            }, 250)
            return true
        } catch (error) {
            voiceRecorder = null
            stopVoiceStream()
            resetVoiceRecording()
            schoolConsole.error('Не удалось начать запись голосового сообщения:', error)
            const message =
                error?.name === 'NotAllowedError' || error?.name === 'SecurityError'
                    ? 'Разрешите сайту доступ к микрофону для записи голосовых сообщений.'
                    : 'Не удалось начать запись голосового сообщения.'
            errorModalStore.openErrorModal(message)
            return false
        }
    }

    const stopRecording = (save = true) =>
        new Promise((resolve) => {
            const recorder = voiceRecorder
            voiceRecorder = null

            if (!recorder) {
                stopVoiceStream()
                resetVoiceRecording()
                resolve(null)
                return
            }

            recorder.onstop = () => {
                stopVoiceStream()
                const chunks = voiceChunks
                voiceChunks = []
                resetVoiceRecording()

                if (!save || !chunks.length) {
                    resolve(null)
                    return
                }

                const mime = recorder.mimeType || getVoiceMimeType() || 'audio/webm'
                const extension = mime.includes('ogg') ? 'ogg' : 'webm'
                const file = new File(
                    [new Blob(chunks, { type: mime })],
                    `Голосовое сообщение.${extension}`,
                    {
                        type: mime,
                        lastModified: Date.now()
                    }
                )
                resolve(file)
            }

            try {
                if (recorder.state !== 'inactive') {
                    recorder.stop()
                } else {
                    stopVoiceStream()
                    resetVoiceRecording()
                    resolve(null)
                }
            } catch (err) {
                schoolConsole.error('Ошибка остановки записи голосового сообщения:', err)
                stopVoiceStream()
                resetVoiceRecording()
                resolve(null)
            }
        })

    const cancelRecording = async () => {
        await stopRecording(false)
    }

    const cleanup = () => {
        if (voiceRecorder) {
            voiceRecorder.onstop = null
            try {
                if (voiceRecorder.state !== 'inactive') {
                    voiceRecorder.stop()
                }
            } catch {
                // ignore cleanup error
            }
            voiceRecorder = null
        }
        stopVoiceStream()
        resetVoiceRecording()
        isSubmittingVoice.value = false
    }

    return {
        isRecordingVoice,
        recordingSeconds,
        isSubmittingVoice,
        startRecording,
        stopRecording,
        cancelRecording,
        cleanup
    }
})
