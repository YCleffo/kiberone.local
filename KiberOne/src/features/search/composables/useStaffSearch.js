import { computed, onBeforeUnmount, ref, watch } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'

const unwrapPayload = (response) => {
    const body = response?.data
    if (!body?.success) return null
    const payload = body.data
    if (Array.isArray(payload)) {
        return {
            results: payload,
            hasMore: false
        }
    }
    const results = Array.isArray(payload?.results) ? payload.results : []
    return {
        results,
        hasMore: Boolean(payload?.hasMore) || Number(payload?.totalCount || 0) > results.length
    }
}

export function useStaffSearch(options = {}) {
    const full = options.full === true
    const debounceMs = options.debounceMs ?? 250

    const query = ref(options.initialQuery || '')
    const results = ref([])
    const hasMore = ref(false)
    const isLoading = ref(false)
    const errorMessage = ref('')

    let debounceTimer = null
    let requestId = 0
    let controller = null
    let disposed = false

    const groupedResults = computed(() => {
        const groups = {}
        for (const item of results.value) {
            const type = item?.type || 'other'
            if (!groups[type]) groups[type] = []
            groups[type].push(item)
        }
        return groups
    })

    const clearResults = () => {
        results.value = []
        hasMore.value = false
    }

    const abortRequest = () => {
        if (controller) {
            controller.abort()
            controller = null
        }
    }

    const performSearch = async (rawQuery = query.value) => {
        const searchText = String(rawQuery || '').trim()
        if (searchText.length < 2) {
            abortRequest()
            requestId += 1
            clearResults()
            errorMessage.value = ''
            isLoading.value = false
            return
        }

        abortRequest()
        const currentRequestId = ++requestId
        controller = new AbortController()
        isLoading.value = true
        errorMessage.value = ''

        try {
            const response = await api.get(apiConfig.staffSearch, {
                params: {
                    q: searchText,
                    ...(full ? { full: 1 } : {})
                },
                signal: controller.signal
            })
            if (disposed || currentRequestId !== requestId) return
            const data = unwrapPayload(response)
            if (!data) {
                clearResults()
                errorMessage.value = 'Поиск временно недоступен'
                return
            }
            results.value = data.results
            hasMore.value = data.hasMore
        } catch (error) {
            if (
                disposed ||
                currentRequestId !== requestId ||
                error?.code === 'ERR_CANCELED' ||
                error?.name === 'CanceledError'
            ) {
                return
            }
            clearResults()
            errorMessage.value = full
                ? 'Не удалось выполнить поиск. Попробуйте еще раз.'
                : 'Не удалось выполнить поиск'
        } finally {
            if (!disposed && currentRequestId === requestId) {
                isLoading.value = false
            }
        }
    }

    const scheduleSearch = (value) => {
        clearTimeout(debounceTimer)
        abortRequest()
        requestId += 1
        clearResults()
        errorMessage.value = ''
        const searchText = String(value || '').trim()
        if (searchText.length < 2) {
            performSearch(searchText)
            return
        }
        isLoading.value = true
        debounceTimer = setTimeout(() => {
            performSearch(searchText)
        }, debounceMs)
    }

    const searchNow = (value = query.value) => {
        clearTimeout(debounceTimer)
        if (value !== undefined && value !== query.value) {
            query.value = value
        }
        return performSearch(value)
    }

    const reset = () => {
        clearTimeout(debounceTimer)
        abortRequest()
        requestId += 1
        query.value = ''
        clearResults()
        errorMessage.value = ''
        isLoading.value = false
    }

    watch(query, scheduleSearch)

    onBeforeUnmount(() => {
        disposed = true
        clearTimeout(debounceTimer)
        abortRequest()
    })

    return {
        query,
        results,
        groupedResults,
        hasMore,
        isLoading,
        errorMessage,
        searchNow,
        reset
    }
}
