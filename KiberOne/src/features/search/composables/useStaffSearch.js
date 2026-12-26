import { computed, onBeforeUnmount, ref, watch } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { searchFilters, searchType } from '@/shared/lib/searchResultMeta.js'

export function useStaffSearch({ full = false, initialQuery = '', initialType = '' } = {}) {
    const query = ref(initialQuery)
    const type = ref(searchType(initialType))
    const text = computed(() => query.value.trim().replace(/\s+/g, ' '))
    const canSearch = computed(() => text.value.length >= 2)
    const results = ref([])
    const moreTypes = ref([])
    const isLoading = ref(false)
    const errorMessage = ref('')
    let page = 0
    let timer
    let controller

    const groupedResults = computed(() => {
        const groups = {}
        for (const item of results.value) {
            (groups[item.type] ??= []).push(item)
        }
        return Object.fromEntries(
            searchFilters.filter(item => groups[item.value]).map(item => [item.value, groups[item.value]])
        )
    })

    const cancel = () => {
        clearTimeout(timer)
        controller?.abort()
    }

    const searchNow = async () => {
        cancel()
        if (!canSearch.value) return
        controller = new AbortController()
        const { signal } = controller
        isLoading.value = true
        errorMessage.value = ''
        try {
            const response = await api.get(apiConfig.staffSearch, {
                params: {
                    q: text.value,
                    ...(full && { full: 1 }),
                    ...(type.value && { type: type.value }),
                    ...(page && { page: page + 1 })
                },
                signal,
                suppressErrorModal: true
            })
            if (signal.aborted) return
            const payload = response.data?.data
            const items = Array.isArray(payload) ? payload : payload?.results
            if (!response.data?.success || !Array.isArray(items)) throw new Error()
            results.value = page ? [...results.value, ...items] : items
            moreTypes.value = payload.moreTypes ?? (payload.hasMore ? Object.keys(groupedResults.value) : [])
            page++
        } catch {
            if (!signal.aborted) errorMessage.value = 'Не удалось выполнить поиск'
        } finally {
            if (!signal.aborted) isLoading.value = false
        }
    }

    watch([text, type], ([query, category], [previousQuery, previousCategory]) => {
        cancel()
        page = 0
        results.value = []
        moreTypes.value = []
        errorMessage.value = ''
        isLoading.value = canSearch.value
        if (!canSearch.value) return
        if (query === previousQuery && category !== previousCategory) void searchNow()
        else timer = setTimeout(searchNow, 220)
    }, { immediate: true, flush: 'sync' })

    const reset = () => {
        query.value = ''
        type.value = ''
    }

    onBeforeUnmount(cancel)
    return { query, text, type, canSearch, results, groupedResults, moreTypes, isLoading, errorMessage, searchNow, reset }
}
