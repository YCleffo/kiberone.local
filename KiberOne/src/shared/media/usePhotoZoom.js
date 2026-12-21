import { reactive, ref, nextTick } from 'vue'
import { clampNumber } from '@/shared/lib/math/number.js'
import { getAppTransitionDuration } from '@/shared/lib/motion.js'

/**
 * Composable for photo zoom and pan logic.
 */
export function usePhotoZoom(photoStageRef, photoRef, { onNavPrev = null, onNavNext = null } = {}) {
    const zoom = ref(1)
    const photoPan = reactive({
        x: 0,
        y: 0,
        dragging: false,
        pointerId: null,
        lastX: 0,
        lastY: 0,
        maxX: 0,
        maxY: 0
    })

    const photoKeyboardAnimating = ref(false)
    const photoKeyboardNavDirection = ref('')
    let photoKeyboardAnimTimerId = 0
    let photoKeyboardNavTimerId = 0
    let frameRef = 0
    let capturedPhotoPointerTarget = null
    let globalPhotoPanListenersAttached = false

    const PHOTO_KEYBOARD_ZOOM_STEP = 0.2
    const PHOTO_KEYBOARD_PAN_BASE_STEP_PX = 72

    function clearPhotoKeyboardAnimationTimer() {
        if (!photoKeyboardAnimTimerId) return
        clearTimeout(photoKeyboardAnimTimerId)
        photoKeyboardAnimTimerId = 0
    }

    function clearPhotoKeyboardNavTimer() {
        if (!photoKeyboardNavTimerId) return
        clearTimeout(photoKeyboardNavTimerId)
        photoKeyboardNavTimerId = 0
    }

    function triggerPhotoKeyboardAnimation() {
        photoKeyboardAnimating.value = true
        clearPhotoKeyboardAnimationTimer()
        photoKeyboardAnimTimerId = setTimeout(() => {
            photoKeyboardAnimTimerId = 0
            photoKeyboardAnimating.value = false
        }, getAppTransitionDuration(8 / 15))
    }

    function triggerPhotoKeyboardNavAnimation(direction) {
        const resolved = String(direction || '')
            .trim()
            .toLowerCase()
        if (!resolved) return
        photoKeyboardNavDirection.value = resolved
        clearPhotoKeyboardNavTimer()
        photoKeyboardNavTimerId = setTimeout(() => {
            photoKeyboardNavTimerId = 0
            photoKeyboardNavDirection.value = ''
        }, getAppTransitionDuration(8 / 15))
    }

    function applyPhotoTransform() {
        const image = photoRef.value
        if (!image) return
        image.style.transform = `translate3d(${photoPan.x}px, ${photoPan.y}px, 0) scale(${zoom.value})`
    }

    function queuePhotoTransform() {
        if (typeof window === 'undefined') return
        if (frameRef) return
        frameRef = window.requestAnimationFrame(() => {
            frameRef = 0
            applyPhotoTransform()
        })
    }

    function cancelPhotoTransformFrame() {
        if (typeof window === 'undefined') return
        if (!frameRef) return
        window.cancelAnimationFrame(frameRef)
        frameRef = 0
    }

    function recomputePhotoBounds() {
        const stage = photoStageRef.value
        const image = photoRef.value
        if (!stage || !image || zoom.value <= 1) {
            photoPan.maxX = 0
            photoPan.maxY = 0
            return
        }
        const stageWidth = Number(stage.clientWidth || 0)
        const stageHeight = Number(stage.clientHeight || 0)
        const imageWidth = Number(image.clientWidth || 0)
        const imageHeight = Number(image.clientHeight || 0)
        if (!stageWidth || !stageHeight || !imageWidth || !imageHeight) {
            photoPan.maxX = 0
            photoPan.maxY = 0
            return
        }
        photoPan.maxX = Math.max(0, (imageWidth * zoom.value - stageWidth) / 2)
        photoPan.maxY = Math.max(0, (imageHeight * zoom.value - stageHeight) / 2)
    }

    function clampPhotoPan() {
        if (zoom.value <= 1) {
            photoPan.x = 0
            photoPan.y = 0
            photoPan.maxX = 0
            photoPan.maxY = 0
            queuePhotoTransform()
            return
        }
        const maxX = Math.max(0, Number(photoPan.maxX || 0))
        const maxY = Math.max(0, Number(photoPan.maxY || 0))
        photoPan.x = clampNumber(photoPan.x, -maxX, maxX)
        photoPan.y = clampNumber(photoPan.y, -maxY, maxY)
        queuePhotoTransform()
    }

    function addGlobalPhotoPanListeners() {
        if (typeof window === 'undefined' || globalPhotoPanListenersAttached) return
        window.addEventListener('pointermove', handlePhotoPointerMove, { passive: false })
        window.addEventListener('pointerup', stopPhotoPan)
        window.addEventListener('pointercancel', stopPhotoPan)
        window.addEventListener('blur', stopPhotoPan)
        globalPhotoPanListenersAttached = true
    }

    function removeGlobalPhotoPanListeners() {
        if (typeof window === 'undefined' || !globalPhotoPanListenersAttached) return
        window.removeEventListener('pointermove', handlePhotoPointerMove)
        window.removeEventListener('pointerup', stopPhotoPan)
        window.removeEventListener('pointercancel', stopPhotoPan)
        window.removeEventListener('blur', stopPhotoPan)
        globalPhotoPanListenersAttached = false
    }

    function capturePhotoPointer(event) {
        const target = photoStageRef.value || event.currentTarget || event.target
        if (!target?.setPointerCapture) return
        try {
            target.setPointerCapture(event.pointerId)
            capturedPhotoPointerTarget = target
        } catch {
            capturedPhotoPointerTarget = null
        }
    }

    function releasePhotoPointer(pointerId) {
        const target = capturedPhotoPointerTarget || photoStageRef.value || photoRef.value
        capturedPhotoPointerTarget = null
        if (!target?.releasePointerCapture || pointerId === null) return
        try {
            if (!target.hasPointerCapture || target.hasPointerCapture(pointerId)) {
                target.releasePointerCapture(pointerId)
            }
        } catch {
            // Pointer capture can already be released by the browser.
        }
    }

    function stopPhotoPan(event) {
        if (!photoPan.dragging) {
            removeGlobalPhotoPanListeners()
            return
        }
        if (
            event?.pointerId !== undefined &&
            photoPan.pointerId !== null &&
            Number(event.pointerId) !== photoPan.pointerId
        ) {
            return
        }

        const pointerId = photoPan.pointerId
        photoPan.dragging = false
        photoPan.pointerId = null
        releasePhotoPointer(pointerId)
        removeGlobalPhotoPanListeners()
    }

    function resetPhotoTransform() {
        clearPhotoKeyboardAnimationTimer()
        clearPhotoKeyboardNavTimer()
        photoKeyboardAnimating.value = false
        photoKeyboardNavDirection.value = ''
        stopPhotoPan()
        zoom.value = 1
        photoPan.x = 0
        photoPan.y = 0
        photoPan.dragging = false
        photoPan.pointerId = null
        photoPan.lastX = 0
        photoPan.lastY = 0
        photoPan.maxX = 0
        photoPan.maxY = 0
        queuePhotoTransform()
    }

    function onPhotoLoad() {
        stopPhotoPan()
        photoPan.x = 0
        photoPan.y = 0
        photoPan.dragging = false
        photoPan.pointerId = null
        photoPan.lastX = 0
        photoPan.lastY = 0
        void nextTick(() => {
            recomputePhotoBounds()
            clampPhotoPan()
        })
    }

    function handlePhotoPointerDown(event) {
        if (!photoRef.value || zoom.value <= 1) return
        if (event.isPrimary === false) return
        if (event.pointerType === 'mouse' && event.button !== 0) return

        event.preventDefault()
        stopPhotoPan()
        photoPan.dragging = true
        photoPan.pointerId = Number(event.pointerId)
        photoPan.lastX = Number(event.clientX || 0)
        photoPan.lastY = Number(event.clientY || 0)
        capturePhotoPointer(event)
        addGlobalPhotoPanListeners()
    }

    function handlePhotoPointerMove(event) {
        if (!photoPan.dragging) return
        if (photoPan.pointerId !== null && Number(event.pointerId) !== photoPan.pointerId) return
        event.preventDefault?.()
        const nextX = Number(event.clientX || 0)
        const nextY = Number(event.clientY || 0)
        const dx = nextX - photoPan.lastX
        const dy = nextY - photoPan.lastY
        photoPan.lastX = nextX
        photoPan.lastY = nextY
        if (!dx && !dy) return
        photoPan.x += dx
        photoPan.y += dy
        clampPhotoPan()
    }

    function handlePhotoWheel(event) {
        if (!photoRef.value || !event.ctrlKey) return
        event.preventDefault()

        const previousZoom = zoom.value
        const step = event.deltaY < 0 ? 0.2 : -0.2
        const nextZoom = clampNumber(previousZoom + step, 1, 4)
        if (nextZoom === previousZoom) return

        const stage = photoStageRef.value
        if (stage) {
            const rect = stage.getBoundingClientRect()
            const anchorX = Number(event.clientX || 0) - rect.left - stage.clientWidth / 2
            const anchorY = Number(event.clientY || 0) - rect.top - stage.clientHeight / 2
            const ratio = nextZoom / previousZoom
            photoPan.x = anchorX - (anchorX - photoPan.x) * ratio
            photoPan.y = anchorY - (anchorY - photoPan.y) * ratio
        }

        zoom.value = nextZoom
        if (zoom.value <= 1) {
            photoPan.x = 0
            photoPan.y = 0
            stopPhotoPan()
            queuePhotoTransform()
        } else {
            recomputePhotoBounds()
            clampPhotoPan()
        }
    }

    function adjustPhotoZoomByDelta(delta, { keyboard = false } = {}) {
        const step = Number(delta || 0)
        if (!Number.isFinite(step) || Math.abs(step) <= 0.0001) return false
        const previousZoom = Math.max(1, Number(zoom.value || 1))
        const nextZoom = clampNumber(previousZoom + step, 1, 4)
        if (nextZoom === previousZoom) return false

        const stage = photoStageRef.value
        if (stage) {
            const anchorX = 0
            const anchorY = 0
            const ratio = nextZoom / previousZoom
            photoPan.x = anchorX - (anchorX - photoPan.x) * ratio
            photoPan.y = anchorY - (anchorY - photoPan.y) * ratio
        }

        if (keyboard) triggerPhotoKeyboardAnimation()
        zoom.value = nextZoom
        if (zoom.value <= 1) {
            photoPan.x = 0
            photoPan.y = 0
            stopPhotoPan()
            queuePhotoTransform()
            return true
        }
        recomputePhotoBounds()
        clampPhotoPan()
        return true
    }

    function photoKeyboardPanStepPx() {
        const stage = photoStageRef.value
        if (!(stage instanceof HTMLElement)) return PHOTO_KEYBOARD_PAN_BASE_STEP_PX
        const minSide = Math.min(
            Math.max(1, Number(stage.clientWidth || 0)),
            Math.max(1, Number(stage.clientHeight || 0))
        )
        return clampNumber(minSide * 0.12, 48, 160)
    }

    function panPhotoByDelta(deltaX, deltaY, { keyboard = false } = {}) {
        if (zoom.value <= 1) return false
        const dx = Number(deltaX || 0)
        const dy = Number(deltaY || 0)
        if (!Number.isFinite(dx) || !Number.isFinite(dy) || (!dx && !dy)) return false
        if (keyboard) triggerPhotoKeyboardAnimation()
        photoPan.x += dx
        photoPan.y += dy
        clampPhotoPan()
        return true
    }

    function handlePhotoKeydown(event) {
        if (event.altKey || event.ctrlKey || event.metaKey) return false

        // Helper to check keys
        const isKey = (key) => event.key === key || event.code === key

        if (isKey('=') || isKey('+') || isKey('NumpadAdd')) {
            event.preventDefault()
            adjustPhotoZoomByDelta(PHOTO_KEYBOARD_ZOOM_STEP, { keyboard: true })
            return true
        }
        if (isKey('-') || isKey('_') || isKey('NumpadSubtract')) {
            event.preventDefault()
            adjustPhotoZoomByDelta(-PHOTO_KEYBOARD_ZOOM_STEP, { keyboard: true })
            return true
        }

        const panStep = photoKeyboardPanStepPx()
        if (zoom.value > 1) {
            if (isKey('ArrowLeft')) {
                event.preventDefault()
                panPhotoByDelta(-panStep, 0, { keyboard: true })
                return true
            }
            if (isKey('ArrowRight')) {
                event.preventDefault()
                panPhotoByDelta(panStep, 0, { keyboard: true })
                return true
            }
            if (isKey('ArrowUp')) {
                event.preventDefault()
                panPhotoByDelta(0, -panStep, { keyboard: true })
                return true
            }
            if (isKey('ArrowDown')) {
                event.preventDefault()
                panPhotoByDelta(0, panStep, { keyboard: true })
                return true
            }
        } else {
            if (isKey('ArrowLeft')) {
                event.preventDefault()
                triggerPhotoKeyboardNavAnimation('left')
                onNavPrev?.()
                return true
            }
            if (isKey('ArrowRight')) {
                event.preventDefault()
                triggerPhotoKeyboardNavAnimation('right')
                onNavNext?.()
                return true
            }
        }

        return false
    }

    function cleanup() {
        stopPhotoPan()
        cancelPhotoTransformFrame()
        clearPhotoKeyboardAnimationTimer()
        clearPhotoKeyboardNavTimer()
    }

    return {
        zoom,
        photoPan,
        photoKeyboardAnimating,
        photoKeyboardNavDirection,
        onPhotoLoad,
        onPhotoWheel: handlePhotoWheel,
        onPhotoPointerDown: handlePhotoPointerDown,
        onPhotoPointerMove: handlePhotoPointerMove,
        onPhotoPointerUp: stopPhotoPan,
        onPhotoPointerCancel: stopPhotoPan,
        onPhotoKeydown: handlePhotoKeydown,
        recomputePhotoBounds,
        clampPhotoPan,
        resetPhotoTransform,
        cleanup
    }
}
