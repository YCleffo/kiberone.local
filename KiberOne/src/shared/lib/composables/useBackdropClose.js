export function useBackdropClose(close, { allowProgrammaticClick = false } = {}) {
    let pointerStartedOnBackdrop = null

    const handleBackdropPointerDown = (event) => {
        pointerStartedOnBackdrop = event.target === event.currentTarget
    }
    const handleBackdropPointerCancel = () => {
        pointerStartedOnBackdrop = false
    }
    const handleBackdropClick = (event) => {
        const startedOnBackdrop =
            pointerStartedOnBackdrop === true ||
            (allowProgrammaticClick && pointerStartedOnBackdrop === null && event.detail === 0)
        pointerStartedOnBackdrop = null
        if (startedOnBackdrop && event.target === event.currentTarget) close(event)
    }

    return { handleBackdropPointerDown, handleBackdropPointerCancel, handleBackdropClick }
}
