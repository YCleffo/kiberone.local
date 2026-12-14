import { computed, onBeforeUnmount, ref, watch } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'

const searchCache = new Map()
const MAX_CACHE_ENTRIES = 50

const readCache = (key, ttl) => {
    const entry = searchCache.get(key)
    if (!entry) return null
    if (Date.now() - entry.createdAt > ttl) {
        searchCache.delete(key)
        return null
    }
    return entry.data
}

const writeCache = (key, data) => {
    if (searchCache.size >= MAX_CACHE_ENTRIES) {
        const oldestKey = searchCache.keys().next().value
        searchCache.delete(oldestKey)
    }
    searchCache.set(key, { data, createdAt: Date.now() })
}

const unwrapPayload = (response) => {
    const body = response?.data
    if (!body?.success) return null
    const payload = body.data
    if (Array.isArray(payload)) {
        return {
            results: payload,
            hasMore: false,
            totalCount: payload.length
        }
    }
    const results = Array.isArray(payload?.results) ? payload.results : []
    return {
        results,
        hasMore: Boolean(payload?.hasMore) || Number(payload?.totalCount || 0) > results.length,
        totalCount: Number(payload?.totalCount ?? results.length)
    }
}

export function useStaffSearch(options = {}) {
    const full = options.full === true
    const debounceMs = options.debounceMs ?? 250
    const cacheTtlMs = options.cacheTtlMs ?? 30000

    const query = ref(options.initialQuery || '')
    const results = ref([])
    const hasMore = ref(false)
    const totalCount = ref(0)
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
        totalCount.value = 0
    }

    const abortRequest = () => {
        if (controller) {
            controller.abort()
            controller = null
        }
    }

    const performSearch = async (rawQuery = query.value, { force = false } = {}) => {
        const searchText = String(rawQuery || '').trim()
        if (searchText.length < 2) {
            abortRequest()
            requestId += 1
            clearResults()
            errorMessage.value = ''
            isLoading.value = false
            return
        }

        const cacheKey = `${full ? 'full' : 'quick'}:${searchText}`
        if (!force) {
            const cached = readCache(cacheKey, cacheTtlMs)
            if (cached) {
                abortRequest()
                requestId += 1
                results.value = cached.results
                hasMore.value = cached.hasMore
                totalCount.value = cached.totalCount
                errorMessage.value = ''
                isLoading.value = false
                return
            }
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
            totalCount.value = data.totalCount
            writeCache(cacheKey, data)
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
        const searchText = String(value || '').trim()
        if (searchText.length < 2) {
            performSearch(searchText)
            return
        }
        debounceTimer = setTimeout(() => {
            performSearch(searchText)
        }, debounceMs)
    }

    const searchNow = (value = query.value) => {
        clearTimeout(debounceTimer)
        if (value !== undefined && value !== query.value) {
            query.value = value
        }
        return performSearch(value, { force: true })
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

    let stopQueryWatch = null
    if (options.reactive !== false) {
        stopQueryWatch = watch(query, (value) => scheduleSearch(value))
    }

    onBeforeUnmount(() => {
        disposed = true
        clearTimeout(debounceTimer)
        abortRequest()
        if (stopQueryWatch) stopQueryWatch()
    })

    return {
        query,
        results,
        groupedResults,
        hasMore,
        totalCount,
        isLoading,
        errorMessage,
        performSearch,
        searchNow,
        reset
    }
}
