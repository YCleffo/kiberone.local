import { onScopeDispose } from 'vue'
import Cropper from 'cropperjs'
import 'cropperjs/dist/cropper.css'

export function useImageCropper(
    imageRef,
    { aspectRatio = 1, outputSize = 800, onReady, onCrop } = {}
) {
    let cropper = null
    let disposed = false

    const destroy = () => {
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
            ready: onReady,
            crop: onCrop
        })
    }
    const getCroppedCanvas = () =>
        cropper?.getCroppedCanvas({ width: outputSize, height: outputSize })
    const getCropData = () => cropper?.getData()
    const rotate = (degrees) => cropper?.rotate(degrees)
    const reset = () => {
        cropper?.reset()
        cropper?.rotateTo(0)
    }

    onScopeDispose(() => {
        disposed = true
        destroy()
    })
    return { init, destroy, getCroppedCanvas, getCropData, rotate, reset }
}
