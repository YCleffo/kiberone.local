import { defineStore } from 'pinia'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { haptic } from '@/shared/lib/directives/vVibrate.js'

export const useErrorModalStore = defineStore('errorModalStore', {
    state: () => ({
        isErrorModalVisible: false,
        errorMessage: '',
        timerId: null
    }),
    actions: {
        openErrorModal(message, timeout = null) {
            const modalStore = useModalStore()
            modalStore.playNotificationSound()
            haptic.trigger('error')

            const shouldPushHistory = !this.isErrorModalVisible
            this.isErrorModalVisible = true
            this.errorMessage = message

            if (this.timerId) {
                clearTimeout(this.timerId)
            }

            const duration = timeout !== null ? timeout : modalStore.notificationDuration
            if (duration > 0) {
                this.timerId = setTimeout(() => {
                    this.closeErrorModal()
                }, duration)
            }

            if (shouldPushHistory) {
                modalStore.pushHistory()
            }
        },
        closeErrorModal() {
            if (!this.isErrorModalVisible) return
            this.isErrorModalVisible = false
            this.errorMessage = ''
            if (this.timerId) {
                clearTimeout(this.timerId)
                this.timerId = null
            }

            const modalStore = useModalStore()
            if (!modalStore.isClosingFromPop) {
                modalStore.closeProgrammatically()
            }
        }
    }
})
