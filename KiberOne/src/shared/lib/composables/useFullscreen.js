import { onMounted, onBeforeUnmount } from 'vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'

export function useFullscreen() {
    const modalStore = useModalStore()
    // let currentZoom = 1
    // const minZoom = 0.7
    // const maxZoom = 1.4

    // const setZoom = (zoom) => {
    //     currentZoom = Math.min(maxZoom, Math.max(minZoom, zoom)) // Ограничение значений
    //     document.body.style.zoom = currentZoom
    // }

    const toggleFullscreen = (element) => {
        if (!document.fullscreenElement) {
            element
                .requestFullscreen()
                .then(() => {
                    modalStore.openFullscreen()
                })
                .catch(() => {})
        } else {
            document
                .exitFullscreen()
                .then(() => {
                    modalStore.closeFullscreen()
                })
                .catch(() => {})
        }
    }

    const handleEscKey = (event) => {
        if (event.key === 'Escape') {
            if (document.fullscreenElement) {
                document
                    .exitFullscreen()
                    .then(() => {
                        modalStore.closeFullscreen()
                    })
                    .catch(() => {})
            }
        }
    }

    const handleFullscreenChange = () => {
        if (document.fullscreenElement) {
            modalStore.openFullscreen()
        } else {
            modalStore.closeFullscreen()
        }
    }

    // const handleFullScreenKey = (event) => {
    //     const key = event.key.toLowerCase()

    //     if ((event.altKey && key === 'z') || key === 'я') {
    //         toggleFullscreen(document.documentElement)
    //     }

    //     if (!event.altKey && (key === 'z' || key === 'я')) {
    //         toggleFullscreen(document.documentElement)
    //     }
    // }

    // const handleFullScreenKey = (event) => {
    //     const key = event.key.toLowerCase()

    //     if (!event.altKey && !event.ctrlKey && !event.shiftKey && (key === 'z' || key === 'я')) {
    //         toggleFullscreen(document.documentElement)
    //     }

    //     if (event.altKey && (key === 'z' || key === 'я')) {
    //         toggleFullscreen(document.documentElement)
    //     }
    // }

    // const handleZoomKey = (event) => {
    //     if (event.ctrlKey) {
    //         if (event.key === '+' || event.key === '=') {
    //             setZoom(currentZoom + 0.1)
    //             event.preventDefault()
    //         } else if (event.key === '-' || event.key === '_') {
    //             setZoom(currentZoom - 0.1)
    //             event.preventDefault()
    //         }
    //     }
    // }

    // let lastTouchDistance = null

    // const handleTouchZoom = (event) => {
    //     if (event.touches.length === 2) {
    //         const touch1 = event.touches[0]
    //         const touch2 = event.touches[1]

    //         const deltaX = touch2.clientX - touch1.clientX
    //         const deltaY = touch2.clientY - touch1.clientY
    //         const distance = Math.sqrt(deltaX ** 2 + deltaY ** 2)

    //         if (lastTouchDistance) {
    //             const zoomFactor = distance / lastTouchDistance
    //             setZoom(currentZoom * zoomFactor)
    //         }
    //         lastTouchDistance = distance
    //     }
    // }

    // const resetTouchZoom = () => {
    //     lastTouchDistance = null
    // }

    onMounted(() => {
        document.addEventListener('fullscreenchange', handleFullscreenChange)
        window.addEventListener('keydown', handleEscKey)
        // window.addEventListener('keydown', handleFullScreenKey)
        // window.addEventListener('keydown', handleZoomKey)

        // window.addEventListener('touchmove', handleTouchZoom, { passive: false })
        // window.addEventListener('touchend', resetTouchZoom)
    })

    onBeforeUnmount(() => {
        document.removeEventListener('fullscreenchange', handleFullscreenChange)
        window.removeEventListener('keydown', handleEscKey)
        // window.removeEventListener('keydown', handleFullScreenKey)
        // window.removeEventListener('keydown', handleZoomKey)

        // window.removeEventListener('touchmove', handleTouchZoom)
        // window.removeEventListener('touchend', resetTouchZoom)
    })

    return {
        toggleFullscreen
    }
}
