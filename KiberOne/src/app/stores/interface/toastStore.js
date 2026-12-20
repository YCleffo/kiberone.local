import { defineStore } from 'pinia'
import { ref } from 'vue'

export const useToastStore = defineStore('toastStore', () => {
    const queue = ref([])
    const currentToast = ref(null)
    const isShowing = ref(false)
    const revision = ref(0)
    let closeTimer = null

    const prepareToast = (toast, count = toast.count || 1) => {
        const next = {
            ...toast,
            count,
            updatedAt: Date.now()
        }

        if (typeof toast.formatMessage === 'function') {
            next.message = toast.formatMessage(count)
        }

        return next
    }

    const mergeGroupedToast = (existing, toast) => {
        const count = Number(existing?.count || 1) + 1
        return prepareToast(
            {
                ...existing,
                ...toast
            },
            count
        )
    }

    const touch = () => {
        revision.value += 1
    }

    const addToast = (toast) => {
        if (!toast || typeof toast !== 'object' || !String(toast.message || '').trim()) {
            return false
        }

        if (toast?.groupKey) {
            if (isShowing.value && currentToast.value?.groupKey === toast.groupKey) {
                currentToast.value = mergeGroupedToast(currentToast.value, toast)
                touch()
                return true
            }

            const existingIndex = queue.value.findIndex((item) => item.groupKey === toast.groupKey)
            if (existingIndex !== -1) {
                queue.value[existingIndex] = mergeGroupedToast(queue.value[existingIndex], toast)
                touch()
                return true
            }
        }

        queue.value.push(prepareToast(toast))
        if (!isShowing.value && !closeTimer) {
            showNext()
        }
        return true
    }

    const showNext = () => {
        if (queue.value.length === 0) {
            currentToast.value = null
            isShowing.value = false
            return
        }

        currentToast.value = queue.value.shift()
        isShowing.value = true
        touch()
    }

    const closeCurrent = () => {
        isShowing.value = false
        // Небольшая задержка перед следующим, чтобы анимация скрытия успела отработать
        if (closeTimer) {
            clearTimeout(closeTimer)
            closeTimer = null
        }
        closeTimer = setTimeout(() => {
            closeTimer = null
            showNext()
        }, 300)
    }

    const resetStore = () => {
        if (closeTimer) {
            clearTimeout(closeTimer)
            closeTimer = null
        }
        queue.value = []
        currentToast.value = null
        isShowing.value = false
        touch()
    }

    return {
        queue,
        currentToast,
        isShowing,
        revision,
        addToast,
        closeCurrent,
        resetStore
    }
})
