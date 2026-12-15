<script setup>
import { ref, onMounted, onUnmounted, watch, computed } from 'vue'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'

const toastStore = useToastStore()
const modalStore = useModalStore()
const progress = ref(100)
let timer = null
let startTime = null

const current = computed(() => toastStore.currentToast)
const queueLength = computed(() => toastStore.queue.length)
const groupedExtraCount = computed(() => Math.max(0, Number(current.value?.count || 1) - 1))
const badgeCount = computed(() => groupedExtraCount.value || queueLength.value)

const effectiveDuration = computed(() => {
    // Use per-toast duration if set, otherwise use global setting
    const toastDuration = current.value?.duration
    if (toastDuration !== undefined && toastDuration !== null) {
        return toastDuration
    }
    return modalStore.notificationDuration
})

const isManualMode = computed(() => effectiveDuration.value === 0)

const startTimer = () => {
    progress.value = 100
    startTime = Date.now()
    if (timer) cancelAnimationFrame(timer)

    // Don't start countdown if manual mode
    if (isManualMode.value) return

    updateProgress()
}

const updateProgress = () => {
    if (!toastStore.isShowing) return

    const duration = effectiveDuration.value || 5000
    const elapsed = Date.now() - startTime
    progress.value = Math.max(0, 100 - (elapsed / duration) * 100)

    if (progress.value > 0) {
        timer = requestAnimationFrame(updateProgress)
    } else {
        handleClose()
    }
}

const handleClose = () => {
    if (timer) cancelAnimationFrame(timer)
    toastStore.closeCurrent()
}

const handleUndo = () => {
    if (current.value?.undoAction) {
        current.value.undoAction()
    }
    handleClose()
}

watch(
    () => toastStore.isShowing,
    (newVal) => {
        if (newVal) {
            startTimer()
        }
    }
)

watch(
    () => toastStore.revision,
    () => {
        if (toastStore.isShowing) {
            startTimer()
        }
    }
)

onMounted(() => {
    if (toastStore.isShowing) startTimer()
})

onUnmounted(() => {
    if (timer) cancelAnimationFrame(timer)
})
</script>

<template>
    <transition name="toast-slide">
        <div v-if="toastStore.isShowing && current" class="toast-container f faic g24">
            <div
                v-if="!isManualMode"
                class="timer-container relative f faic fjcc"
                @click="handleClose"
            >
                <svg class="progress-ring" width="40" height="40">
                    <circle
                        class="progress-ring__circle"
                        stroke="var(--main-color)"
                        stroke-width="2"
                        fill="transparent"
                        r="17"
                        cx="20"
                        cy="20"
                        :style="{ strokeDashoffset: (106 * (100 - progress)) / 100 }"
                    />
                </svg>
                <span v-if="badgeCount > 0" class="queue-badge f faic fjcc">{{ badgeCount }}</span>
            </div>

            <div class="f fdc fjcc g6 toast-text-container">
                <span class="toast-msg">{{ current.message }}</span>
                <AppButton
                    v-if="current.undoAction"
                    variant="primary"
                    class="undo-btn h-35"
                    @click="handleUndo"
                >
                    ОТМЕНИТЬ
                </AppButton>
            </div>

            <AppButton v-if="isManualMode" class="toast-close-btn f faic fjcc" @click="handleClose">
                <AppIcon name="close-cross" :size="20" viewBox="0 0 36 36" />
            </AppButton>
        </div>
    </transition>
</template>
<style scoped>
.toast-container {
    position: fixed;
    bottom: 40px;
    left: 50%;
    transform: translateX(-50%);
    background: var(--surface-primary);

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(15px);
    }

    padding: var(--padding-12) var(--padding-24);
    border-radius: var(--border-radius-30);
    z-index: 1000000;
    min-width: 350px;
    max-width: 80dvw;
    box-shadow: 0 0 0 2px var(--main-color);
}

.timer-container {
    cursor: pointer;
    width: 40px;
    height: 40px;
    position: relative;
    flex-shrink: 0;
}

.progress-ring__circle {
    transition: stroke-dashoffset var(--motion-duration-instant) var(--motion-ease-linear);
    transform: rotate(-90deg);
    transform-origin: 50% 50%;
    stroke-dasharray: 106;
}

.queue-badge {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    font-size: 14px;
    color: var(--interactive-color);
}

.toast-text-container {
    min-width: 0;
    flex: 1;
}

.toast-msg {
    color: var(--blue__white);
    font-size: 16px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.undo-btn {
    font-size: 12px;
    padding: 0 var(--padding-12);
    width: fit-content;
}

.undo-btn:hover {
    opacity: 0.7;
}

.toast-close-btn {
    background: none;
    cursor: pointer;
    padding: var(--padding-6);
    border-radius: var(--border-radius-50);
    color: var(--blue__white);
    opacity: 0.6;
    transition: all var(--app-transition-speed) var(--motion-ease-standard);
    flex-shrink: 0;
}

.toast-close-btn:hover {
    opacity: 1;
    background: var(--surface-primary);
}
</style>
