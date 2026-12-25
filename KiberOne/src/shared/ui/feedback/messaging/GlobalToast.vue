<script setup>
import { ref, onMounted, onUnmounted, watch, computed } from 'vue'
import { hasBlockingDialog } from '@/shared/lib/composables/useDialogLayer.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'

const toastStore = useToastStore()
const preferences = useUiPreferencesStore()
const progress = ref(100)
const toastRef = ref(null)
const borderGeometry = ref({ width: 0, height: 0, radius: 0 })
let timer = null
let closeTimer = null
let startTime = null
let resizeObserver = null

const isToastVisible = computed(() => toastStore.isShowing && !hasBlockingDialog.value)
const current = computed(() => toastStore.currentToast)
const toastDuration = computed(() => {
    if (current.value?.duration === 0) return 0
    if (preferences.notificationDuration === null || preferences.notificationDuration === '') return 3000
    const duration = Number(preferences.notificationDuration)
    return Number.isFinite(duration) && duration >= 0 ? duration : 3000
})
const message = computed(() => {
    if (!current.value) return ''
    if (!preferences.showNotificationPreviews && current.value.hiddenMessage) {
        return current.value.count > 1
            ? `${current.value.hiddenMessage} (${current.value.count})`
            : current.value.hiddenMessage
    }
    return current.value.message
})

const borderPath = computed(() => {
    const { width, height, radius } = borderGeometry.value
    const right = width - 1
    const bottom = height - 1
    const corner = `A ${radius} ${radius} 0 0 0`
    return [
        `M ${width / 2} ${bottom}`,
        `H ${right - radius}`,
        `${corner} ${right} ${bottom - radius}`,
        `V ${1 + radius}`,
        `${corner} ${right - radius} 1`,
        `H ${1 + radius}`,
        `${corner} 1 ${1 + radius}`,
        `V ${bottom - radius}`,
        `${corner} ${1 + radius} ${bottom}`,
        'Z'
    ].join(' ')
})

const updateBorderGeometry = () => {
    const element = toastRef.value
    if (!element) return
    const width = element.clientWidth
    const height = element.clientHeight
    if (width <= 2 || height <= 2) return
    const outerRadius = parseFloat(getComputedStyle(element).borderTopLeftRadius) || 0
    const radius = Math.max(0, Math.min(outerRadius, width / 2, height / 2) - 1)
    borderGeometry.value = { width, height, radius }
}

const stopTimer = () => {
    if (timer !== null) cancelAnimationFrame(timer)
    if (closeTimer !== null) clearTimeout(closeTimer)
    timer = null
    closeTimer = null
}

const startTimer = () => {
    stopTimer()
    progress.value = 100
    startTime = Date.now()
    updateBorderGeometry()

    if (toastDuration.value === 0) return

    closeTimer = setTimeout(handleClose, toastDuration.value)
    updateProgress()
}

const updateProgress = () => {
    if (!isToastVisible.value) return

    const elapsed = Date.now() - startTime
    progress.value = Math.max(0, 100 - (elapsed / toastDuration.value) * 100)

    if (progress.value > 0) {
        timer = requestAnimationFrame(updateProgress)
    }
}

const handleClose = () => {
    stopTimer()
    if (!toastStore.isShowing) return
    toastStore.closeCurrent()
}

const handleUndo = async () => {
    const undoAction = current.value?.undoAction
    handleClose()
    if (!undoAction) return
    try {
        const result = await undoAction()
        if (result === true) toastStore.addToast({ message: 'Изменения отменены' })
        else if (result === false) toastStore.addToast({ message: 'Не удалось отменить изменения' })
    } catch {
        toastStore.addToast({ message: 'Не удалось отменить изменения' })
    }
}

watch(
    [isToastVisible, () => toastStore.revision, toastDuration],
    ([visible]) => {
        if (visible) startTimer()
        else stopTimer()
    }
)

watch(
    toastRef,
    (element, previous) => {
        if (previous) resizeObserver?.unobserve(previous)
        if (element) {
            resizeObserver?.observe(element)
            updateBorderGeometry()
        }
    },
    { flush: 'post' }
)

onMounted(() => {
    if (typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(updateBorderGeometry)
        if (toastRef.value) resizeObserver.observe(toastRef.value)
    }
    if (isToastVisible.value) startTimer()
})

onUnmounted(() => {
    stopTimer()
    resizeObserver?.disconnect()
})
</script>

<template>
    <Teleport to="body">
        <div v-show="!hasBlockingDialog">
            <transition name="k-toast">
                <div
                    v-if="toastStore.isShowing && current"
                    ref="toastRef"
                    class="toast-container f faic g8"
                    role="status"
                    aria-live="polite"
                >
                    <svg
                        v-if="borderGeometry.width > 2 && borderGeometry.height > 2"
                        class="toast-progress-border"
                        :viewBox="`0 0 ${borderGeometry.width} ${borderGeometry.height}`"
                        aria-hidden="true"
                    >
                        <path
                            :d="borderPath"
                            fill="none"
                            stroke="var(--main-color)"
                            stroke-width="2"
                            pathLength="100"
                            stroke-dasharray="100"
                            :stroke-dashoffset="progress - 100"
                        />
                    </svg>
                    <AppButton
                        class="toast-dismiss"
                        aria-label="Закрыть уведомление"
                        @click="handleClose"
                    />

                    <div class="f fdc fjcc g6 toast-text-container">
                        <span class="toast-msg">{{ message }}</span>
                    </div>
                    <AppButton
                        v-if="current.undoAction"
                        variant="primary"
                        size="sm"
                        class="undo-btn"
                        @click="handleUndo"
                    >
                        Отменить
                    </AppButton>
                </div>
            </transition>
        </div>
    </Teleport>
</template>
<style scoped>
.toast-container {
    position: fixed;
    --toast-page-inset: var(--padding-24);
    bottom: calc(var(--toast-page-inset) + var(--padding-12) + env(safe-area-inset-bottom, 0px));
    left: 50%;
    transform: translateX(-50%);
    background: var(--surface-primary);

    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    z-index: var(--z-toast);
    width: max-content;
    max-width: min(380px, calc(90dvw / var(--ui-scale, 1)));
    min-height: 38px;
    box-shadow: 0 4px 12px var(--shadow-soft);
}

@media (max-width: 1440px) {
    .toast-container {
        --toast-page-inset: var(--padding-12);
    }
}

@media (max-width: 768px) {
    .toast-container {
        --toast-page-inset: var(--padding-6);
    }
}

.toast-progress-border {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
}

.toast-dismiss {
    position: absolute;
    inset: 0;
    z-index: 1;
    border-radius: inherit;
    background: var(--transparent);
    cursor: pointer;
}

.toast-text-container {
    min-width: 0;
    flex: 1;
}

.toast-msg {
    color: var(--interactive-color);
    font-size: var(--font-size-13);
    line-height: 1.35;
    overflow-wrap: anywhere;
}

.undo-btn {
    position: relative;
    z-index: 2;
    font-size: var(--font-size-12);
    padding: 0 var(--padding-8);
    min-height: 26px;
    flex-shrink: 0;
    width: fit-content;
}
</style>
