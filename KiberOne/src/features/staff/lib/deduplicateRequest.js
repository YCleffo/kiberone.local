import { ref } from 'vue'

/**
 * Creates a deduplicated loader for fetching collection data into a Vue ref.
 * Prevents multiple simultaneous network calls and caches loaded data unless force=true.
 *
 * `load.loading` — реактивный флаг активной загрузки: позволяет интерфейсу
 * различать «данные ещё загружаются» и «данных действительно нет» (иначе
 * пустое состояние моргает до прихода ответа).
 *
 * @param {import('vue').Ref<any>} targetRef - Ref that holds the loaded collection
 * @param {() => Promise<any>} fetcher - Async loader returning the updated data
 * @returns {(force?: boolean) => Promise<any>}
 */
export function createDeduplicatedLoader(targetRef, fetcher) {
    let pendingPromise = null
    let hasLoaded = false
    let generation = 0
    const loading = ref(false)
    const error = ref(null)

    const load = async (force = false) => {
        if (!force && hasLoaded) {
            return targetRef.value
        }

        if (pendingPromise) {
            return pendingPromise
        }

        const requestGeneration = generation
        error.value = null
        loading.value = true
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
            } catch (reason) {
                if (requestGeneration === generation) error.value = reason
                throw reason
            } finally {
                if (requestGeneration === generation) {
                    pendingPromise = null
                    loading.value = false
                }
            }
        })()

        return pendingPromise
    }

    load.reset = () => {
        generation += 1
        hasLoaded = false
        pendingPromise = null
        error.value = null
        loading.value = false
    }

    load.loading = loading
    load.error = error

    return load
}
