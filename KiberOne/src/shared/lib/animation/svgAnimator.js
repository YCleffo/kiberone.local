const runningAnimations = new WeakMap()

export const playSvgAnimation = (svg, tracks, options = {}) => {
    if (!svg) return Promise.resolve(false)

    const {
        lock = true
    } = options

    if (lock && runningAnimations.has(svg)) {
        return runningAnimations.get(svg)
    }

    const animations = []

    tracks.forEach(track => {
        const elements = svg.querySelectorAll(track.selector)

        elements.forEach((element, index) => {
            const animation = element.animate(
                track.keyframes,
                {
                    duration: track.duration ?? 400,
                    easing: track.easing ?? 'cubic-bezier(0.2, 0.8, 0.2, 1)',
                    delay: (track.delay ?? 0) + (track.stagger ?? 0) * index,
                    iterations: track.iterations ?? 1,
                    direction: track.direction ?? 'normal',
                    fill: track.fill ?? 'none'
                }
            )

            animations.push(animation)
        })
    })

    if (!animations.length) {
        return Promise.resolve(false)
    }

    const promise = Promise.allSettled(
        animations.map(animation => animation.finished)
    ).finally(() => {
        runningAnimations.delete(svg)
    })

    runningAnimations.set(svg, promise)

    return promise
}

export const isSvgAnimating = svg => {
    return Boolean(svg && runningAnimations.has(svg))
}