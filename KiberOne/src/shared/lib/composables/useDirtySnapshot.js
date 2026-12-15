import { ref, computed } from 'vue'

/**
 * Normalizes an arbitrary value or form state object into a stable JSON string.
 * Functions and undefined values are handled predictably.
 *
 * @param {any} val
 * @returns {string}
 */
function serializeValue(val) {
    try {
        return JSON.stringify(val ?? null)
    } catch {
        return ''
    }
}

/**
 * Tracks dirty status of a form or state snapshot.
 *
 * @param {Function} snapshotGetter - function returning current state to compare against initial
 * @param {Object} [options]
 * @param {any} [options.initialValue] - optional initial snapshot value
 * @param {Function} [options.customIsDirty] - optional override for dirty evaluation
 */
export function useDirtySnapshot(
    snapshotGetter,
    { initialValue = null, customIsDirty = null } = {}
) {
    const initialSnapshot = ref(
        initialValue !== null ? serializeValue(initialValue) : serializeValue(snapshotGetter())
    )

    const isDirty = computed(() => {
        if (typeof customIsDirty === 'function') {
            return customIsDirty(snapshotGetter(), initialSnapshot.value)
        }
        return serializeValue(snapshotGetter()) !== initialSnapshot.value
    })

    const resetDirty = (newInitialState = null) => {
        initialSnapshot.value =
            newInitialState !== null
                ? serializeValue(newInitialState)
                : serializeValue(snapshotGetter())
    }

    const setInitialSnapshot = (value) => {
        initialSnapshot.value = serializeValue(value)
    }

    return {
        isDirty,
        resetDirty,
        setInitialSnapshot,
        initialSnapshot
    }
}
