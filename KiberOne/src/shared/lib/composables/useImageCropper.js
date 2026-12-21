import { onScopeDispose, ref } from 'vue'
import Cropper from 'cropperjs'
import 'cropperjs/dist/cropper.css'

export function useImageCropper(
    imageRef,
    { aspectRatio = 1, outputSize = 800, onReady, onCrop } = {}
) {
    let cropper = null
    let disposed = false
    let resizeObserver = null
    const isReady = ref(false)

    const destroy = () => {
        resizeObserver?.disconnect()
        resizeObserver = null
        isReady.value = false
        cropper?.destroy()
        cropper = null
    }
    const init = () => {
        if (disposed || !imageRef.value) return
        destroy()
        cropper = new Cropper(imageRef.value, {
            aspectRatio,
            viewMode: 1,
            dragMode: 'move',
            autoCropArea: 1,
            responsive: true,
            restore: true,
            zoomOnTouch: true,
            ready: (event) => {
                isReady.value = true
                onReady?.(event)
            },
            crop: onCrop
        })
        if (typeof ResizeObserver !== 'undefined' && imageRef.value.parentElement) {
            resizeObserver = new ResizeObserver(() => {
                if (isReady.value) cropper?.resize?.()
            })
            resizeObserver.observe(imageRef.value.parentElement)
        }
    }
    const getCroppedCanvas = () =>
        cropper?.getCroppedCanvas({ width: outputSize, height: outputSize })
    const getCropData = () => cropper?.getData()
    const rotate = (degrees) => cropper?.rotate(degrees)
    const zoom = (ratio) => cropper?.zoom(ratio)
    const flip = (axis) => {
        if (!cropper) return
        const data = cropper.getData()
        if (axis === 'horizontal') cropper.scaleX(-(data.scaleX || 1))
        else cropper.scaleY(-(data.scaleY || 1))
    }
    const reset = () => {
        cropper?.reset()
        cropper?.rotateTo(0)
    }

    onScopeDispose(() => {
        disposed = true
        destroy()
    })
    return { init, destroy, getCroppedCanvas, getCropData, rotate, zoom, flip, reset, isReady }
}
