import { computed, onBeforeUnmount, ref } from 'vue'

export const EMAIL_CODE_RESEND_DELAYS = Object.freeze([60, 120, 300])

export function useEmailCodeResend({ onResend = null, delays = EMAIL_CODE_RESEND_DELAYS } = {}) {
    const remainingSeconds = ref(0)
    const attempt = ref(0)
    const isResending = ref(false)
    let timer = null
    let endsAt = 0

    const stopTimer = () => {
        if (timer !== null) {
            clearInterval(timer)
            timer = null
        }
    }

    const tick = () => {
        remainingSeconds.value = Math.max(0, Math.ceil((endsAt - Date.now()) / 1000))
        if (remainingSeconds.value <= 0) {
            remainingSeconds.value = 0
            stopTimer()
        }
    }

    const startCooldown = (explicitSeconds) => {
        const delay =
            explicitSeconds ?? delays[Math.min(attempt.value, Math.max(0, delays.length - 1))] ?? 60
        attempt.value += 1
        remainingSeconds.value = delay
        endsAt = Date.now() + delay * 1000
        stopTimer()
        timer = setInterval(tick, 1000)
    }

    const resetCooldown = () => {
        stopTimer()
        remainingSeconds.value = 0
        attempt.value = 0
    }

    const canResend = computed(() => remainingSeconds.value <= 0 && !isResending.value)
    const formattedRemaining = computed(() => {
        const total = Math.max(0, remainingSeconds.value)
        const minutes = Math.floor(total / 60)
        const seconds = total % 60
        return `${minutes}:${String(seconds).padStart(2, '0')}`
    })

    const resend = async () => {
        if (!canResend.value || typeof onResend !== 'function') return false
        isResending.value = true
        try {
            const result = await onResend()
            if (result !== false) startCooldown()
            return result
        } finally {
            isResending.value = false
        }
    }

    onBeforeUnmount(stopTimer)

    return {
        remainingSeconds,
        attempt,
        isResending,
        canResend,
        formattedRemaining,
        startCooldown,
        resetCooldown,
        resend
    }
}
