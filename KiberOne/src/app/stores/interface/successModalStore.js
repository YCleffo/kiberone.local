import { defineStore } from 'pinia'
import { useModalStore } from '@/app/stores/interface/modalStore.js'

export const useSuccessModalStore = defineStore('successModalStore', {
    state: () => ({
        isSuccessModalVisible: false,
        successMessage: '',
        successMessageTitle: '',
        timerId: null
    }),
    actions: {
        opensuccessModal(title, message, timeout = null) {
            const modalStore = useModalStore()
            modalStore.playNotificationSound()

            const shouldPushHistory = !this.isSuccessModalVisible
            this.isSuccessModalVisible = true
            this.successMessageTitle = title
            this.successMessage = message

            if (this.timerId) {
                clearTimeout(this.timerId)
            }

            const duration = timeout !== null ? timeout : modalStore.notificationDuration
            if (duration > 0) {
                this.timerId = setTimeout(() => {
                    this.closeSuccessModal()
                }, duration)
            }

            if (shouldPushHistory && duration <= 0) {
                modalStore.pushHistory()
            }
        },
        closeSuccessModal() {
            if (!this.isSuccessModalVisible) return
            this.isSuccessModalVisible = false
            this.successMessageTitle = ''
            this.successMessage = ''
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
