import { ref } from 'vue'

/**
 * Handles async execution state with automatic error wrapping and try/finally guarantees.
 *
 * @param {Function} asyncFn - async operation to wrap
 * @param {Object} [options]
 * @param {Function} [options.onError] - optional error handler callback
 */
export function useAsyncAction(asyncFn, { onError = null } = {}) {
    const isLoading = ref(false)
    const error = ref(null)

    const execute = async (...args) => {
        isLoading.value = true
        error.value = null
        try {
            return await asyncFn(...args)
        } catch (err) {
            error.value = err
            if (typeof onError === 'function') {
                onError(err)
            } else {
                throw err
            }
        } finally {
            isLoading.value = false
        }
    }

    return {
        isLoading,
        error,
        execute
    }
}
