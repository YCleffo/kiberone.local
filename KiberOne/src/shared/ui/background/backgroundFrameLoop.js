// At most one animation frame is queued; static rendering is explicitly invalidated.
export const createBackgroundFrameLoop = (render, canRender, animate) => {
    let frame = null
    let lastTimestamp = null
    let elapsed = 0
    const request = () => {
        if (frame !== null || !canRender()) return
        frame = window.requestAnimationFrame((time) => {
            frame = null
            if (!canRender()) return
            if (lastTimestamp !== null) elapsed += Math.max(0, time - lastTimestamp)
            lastTimestamp = time
            render(elapsed)
            if (animate()) request()
        })
    }
    const stop = () => {
        if (frame !== null) window.cancelAnimationFrame(frame)
        frame = null
        lastTimestamp = null
    }
    return { request, stop }
}
