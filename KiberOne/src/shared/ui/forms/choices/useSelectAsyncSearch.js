import { computed, ref, nextTick, onScopeDispose } from 'vue'
import { normalizeAppSelectOption } from './appSelectUtils.js'

export function useSelectAsyncSearch({ props, searchTerm, onResults }) {
    const usingAsyncSearch = computed(() => typeof props.asyncSearch === 'function')
    const asyncLoading = ref(false)
    const asyncError = ref('')
    const remoteOptions = ref([])
    let searchTimerId = 0
    let searchRequestId = 0

    function clearSearchTimer() {
        if (searchTimerId) clearTimeout(searchTimerId)
        searchTimerId = 0
        searchRequestId++
    }

    async function runAsyncSearch(query) {
        if (!usingAsyncSearch.value) return
        const requestId = ++searchRequestId
        asyncLoading.value = true
        asyncError.value = ''
        try {
            const response = await props.asyncSearch(query)
            if (requestId !== searchRequestId) return
            const rows = Array.isArray(response) ? response : []
            remoteOptions.value = rows.map((row) => normalizeAppSelectOption(row))
        } catch (error) {
            if (requestId !== searchRequestId) return
            remoteOptions.value = []
            asyncError.value = String(error?.message || 'Не удалось загрузить варианты.')
        } finally {
            if (requestId === searchRequestId) {
                asyncLoading.value = false
                nextTick(() => {
                    onResults()
                })
            }
        }
    }

    function scheduleAsyncSearch() {
        if (!usingAsyncSearch.value) return
        clearSearchTimer()
        const query = String(searchTerm.value || '').trim()
        const minLen = Math.max(0, Number(props.minSearchLength || 0))
        if (!query && minLen > 0) {
            remoteOptions.value = []
            asyncLoading.value = false
            asyncError.value = ''
            return
        }
        const delay = Math.max(0, Number(props.debounceMs || 0))
        searchTimerId = setTimeout(() => {
            searchTimerId = 0
            void runAsyncSearch(query)
        }, delay)
    }

    onScopeDispose(clearSearchTimer)
    return {
        usingAsyncSearch,
        asyncLoading,
        asyncError,
        remoteOptions,
        clearSearchTimer,
        scheduleAsyncSearch
    }
}
