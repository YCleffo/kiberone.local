import { computed, onBeforeUnmount, ref } from 'vue'

export const CPS_TIME_TARGETS = [1, 5, 10, 15, 20, 30, 45, 60]
export const CPS_CLICK_TARGETS = [10, 25, 50, 100, 200]

export const calculateCps = (clicks, elapsedMs) =>
    elapsedMs > 0 ? Math.round(clicks * 100000 / elapsedMs) / 100 : 0

const createAttemptId = () =>
    Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) =>
        byte.toString(16).padStart(2, '0')
    ).join('')

export function useCpsSession(onFinish) {
    const mode = ref('time')
    const target = ref(5)
    const status = ref('ready')
    const clicks = ref(0)
    const elapsedMs = ref(0)
    const result = ref(null)
    let startedAt = null
    let timer = null
    let attemptId = null

    const targets = computed(() => mode.value === 'time' ? CPS_TIME_TARGETS : CPS_CLICK_TARGETS)
    const running = computed(() => status.value === 'running')
    const cps = computed(() => calculateCps(clicks.value, elapsedMs.value))
    const progress = computed(() => Math.min(1, mode.value === 'time'
        ? elapsedMs.value / (target.value * 1000)
        : clicks.value / target.value))

    function stopTimer() {
        if (timer !== null) clearInterval(timer)
        timer = null
    }

    function finish() {
        if (!running.value) return
        stopTimer()
        status.value = 'finished'
        result.value = {
            attempt_id: attemptId,
            mode: mode.value,
            target: target.value,
            clicks: clicks.value,
            elapsed_ms: Math.max(1, Math.round(elapsedMs.value)),
            created_at: new Date().toISOString()
        }
        onFinish(result.value)
    }

    function updateClock(now = performance.now()) {
        if (!running.value) return
        const elapsed = Math.max(0, now - startedAt)
        if (mode.value === 'time' && elapsed >= target.value * 1000) {
            elapsedMs.value = target.value * 1000
            finish()
        } else {
            elapsedMs.value = elapsed
        }
    }

    function registerClick() {
        if (status.value === 'finished') return
        const now = performance.now()
        if (status.value === 'ready') {
            attemptId = createAttemptId()
            startedAt = now
            status.value = 'running'
            timer = setInterval(updateClock, 40)
        } else {
            updateClock(now)
        }

        if (!running.value) return
        clicks.value++
        if (mode.value === 'clicks' && clicks.value === target.value) {
            elapsedMs.value = Math.max(1, now - startedAt)
            finish()
        }
    }

    function restart() {
        stopTimer()
        startedAt = null
        attemptId = null
        clicks.value = 0
        elapsedMs.value = 0
        result.value = null
        status.value = 'ready'
    }

    function setMode(value) {
        if (running.value || !['time', 'clicks'].includes(value) || mode.value === value) return
        mode.value = value
        target.value = value === 'time' ? 5 : 10
        restart()
    }

    function setTarget(value) {
        if (running.value || !targets.value.includes(value) || target.value === value) return
        target.value = value
        restart()
    }

    onBeforeUnmount(stopTimer)

    return {
        mode, target, targets, status, running, clicks, elapsedMs, result, cps, progress,
        registerClick, restart, setMode, setTarget
    }
}
