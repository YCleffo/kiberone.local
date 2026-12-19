import { onBeforeUnmount, onMounted, ref } from 'vue'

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
        const duration = 500
        const interval = 20
        const steps = duration / interval
        let currentStep = 0

        progressTimer = setInterval(() => {
            currentStep++
            progress.value = Math.min(100, Math.round((currentStep / steps) * 100))

            if (currentStep >= steps) {
                clearInterval(progressTimer)
                progressTimer = null
                scheduleLoaderTimeout(() => {
                    loading.value = false
                    scheduleLoaderTimeout(() => {
                        fadeIn.value = true
                        scheduleLoaderTimeout(() => {
                            fadeIn.value = false
                            isLoaded.value = true
                        }, 600)
                    }, 50)
                }, 500)
            }
        }, interval)
    })

    onBeforeUnmount(() => {
        clearLoaderTimers()
    })

    return { loading, fadeIn, isLoaded, progress }
}