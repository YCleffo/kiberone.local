/**
 * Creates a deduplicated loader for fetching collection data into a Vue ref.
 * Prevents multiple simultaneous network calls and caches loaded data unless force=true.
 *
 * @param {import('vue').Ref<any>} targetRef - Ref that holds the loaded collection
 * @param {() => Promise<any>} fetcher - Async loader returning the updated data
 * @returns {(force?: boolean) => Promise<any>}
 */
export function createDeduplicatedLoader(targetRef, fetcher) {
    let pendingPromise = null
    let hasLoaded = false
    let generation = 0

    const load = async (force = false) => {
        if (!force && hasLoaded) {
            return targetRef.value
        }

        if (pendingPromise) {
            return pendingPromise
        }

        const requestGeneration = generation
        pendingPromise = (async () => {
            try {
                const result = await fetcher()
                if (requestGeneration === generation) {
                    if (result !== undefined) {
                        targetRef.value = result
                    }
                    hasLoaded = true
                }
                return targetRef.value
            } finally {
                if (requestGeneration === generation) {
                    pendingPromise = null
                }
            }
        })()

        return pendingPromise
    }

    load.reset = () => {
        generation += 1
        hasLoaded = false
        pendingPromise = null
    }

    return load
}
