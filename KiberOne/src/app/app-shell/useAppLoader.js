import { onBeforeUnmount, onMounted, ref } from 'vue'
import { getAppTransitionDuration } from '@/shared/lib/motion.js'

export function useAppLoader() {
    const loading = ref(true)
    const fadeIn = ref(false)
    const isLoaded = ref(false)
    const progress = ref(0)
    const loaderTimeouts = new Set()
    let progressTimer = null

    const scheduleLoaderTimeout = (callback, delay) => {
        const timeoutId = window.setTimeout(() => {
            loaderTimeouts.delete(timeoutId)
            callback()
        }, delay)
        loaderTimeouts.add(timeoutId)
        return timeoutId
    }

    const clearLoaderTimers = () => {
        if (progressTimer) {
            clearInterval(progressTimer)
            progressTimer = null
        }
        loaderTimeouts.forEach((timeoutId) => clearTimeout(timeoutId))
        loaderTimeouts.clear()
    }

    onMounted(() => {
        const duration = getAppTransitionDuration()
        if (!duration) {
            progress.value = 100
            loading.value = false
            isLoaded.value = true
            return
        }
        const interval = 20
        const steps = Math.max(1, Math.ceil(duration / interval))
        let currentStep = 0

        progressTimer = setInterval(() => {
            currentStep++
            progress.value = Math.min(100, Math.round((currentStep / steps) * 100))

            if (currentStep >= steps) {
                clearInterval(progressTimer)
                progressTimer = null
                loading.value = false
                fadeIn.value = true
                scheduleLoaderTimeout(() => {
                    fadeIn.value = false
                    isLoaded.value = true
                }, getAppTransitionDuration(2 / 3))
            }
        }, interval)
    })

    onBeforeUnmount(() => {
        clearLoaderTimers()
    })

    return { loading, fadeIn, isLoaded, progress }
}
