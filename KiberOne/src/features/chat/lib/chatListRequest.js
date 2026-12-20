const INITIAL_REFRESH_WINDOW_MS = 4000

// Coalesce simultaneous callers and closely spaced startup refreshes.
export const createChatListRequest = () => {
    let flight = null
    let lastSuccess = null

    const cancel = () => {
        flight?.controller.abort()
        flight = null
        lastSuccess = null
    }

    const run = (key, load, { signal, background = false, force = false } = {}) => {
        if (signal?.aborted) return Promise.resolve(false)
        if (force || (flight && flight.key !== key)) cancel()
        if (!flight && lastSuccess && lastSuccess.key === key && Date.now() - lastSuccess.completedAt < INITIAL_REFRESH_WINDOW_MS) {
            return Promise.resolve(true)
        }
        if (!flight) {
            const current = {
                key,
                controller: new AbortController(),
                callers: 0,
                foreground: !background
            }
            flight = current
            current.promise = Promise.resolve()
                .then(() => load(current.controller.signal, () => !current.foreground))
                .then((result) => {
                    if (result && flight === current && !current.controller.signal.aborted) {
                        lastSuccess = { key, completedAt: Date.now() }
                    }
                    return result
                })
                .finally(() => { if (flight === current) flight = null })
        }
        const current = flight
        current.callers++
        if (!background) current.foreground = true

        return new Promise((resolve, reject) => {
            let finished = false
            const finish = (callback, value) => {
                if (finished) return
                finished = true
                signal?.removeEventListener('abort', onAbort)
                current.callers--
                callback(value)
            }
            const onAbort = () => {
                finish(resolve, false)
                if (current.callers === 0 && flight === current) cancel()
            }
            signal?.addEventListener('abort', onAbort, { once: true })
            current.promise.then(
                (result) => finish(resolve, result),
                (error) => finish(reject, error)
            )
        })
    }

    return { run, cancel }
}
