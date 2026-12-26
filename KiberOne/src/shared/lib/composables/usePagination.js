import { computed, ref, unref, watch } from 'vue'

/**
 * Calculates pagination page numbers with a sliding window and ellipsis ('...').
 *
 * @param {number|import('vue').Ref<number>} currentPage - Current active page (1-based)
 * @param {number|import('vue').Ref<number>} totalPages - Total count of pages
 * @param {number} [maxVisible=7] - Maximum number of page buttons before condensing with ellipses
 * @returns {(number|string)[]} Array of page numbers and '...' separators
 */
export function calculatePaginationPages(currentPage, totalPages, maxVisible = 7) {
    const total = Math.max(0, Number(unref(totalPages)) || 0)
    const current = Math.max(1, Math.min(total || 1, Number(unref(currentPage)) || 1))

    if (total <= maxVisible) {
        return Array.from({ length: total }, (_, i) => i + 1)
    }

    if (current <= 4) {
        return [1, 2, 3, 4, 5, '...', total]
    }

    if (current >= total - 3) {
        return [1, '...', total - 4, total - 3, total - 2, total - 1, total]
    }

    return [1, '...', current - 1, current, current + 1, '...', total]
}

/**
 * Composable for managing pagination state and page calculations.
 *
 * @param {Object} options
 * @param {import('vue').Ref<number>} [options.currentPage]
 * @param {import('vue').Ref<number>} [options.totalPages]
 * @param {number} [options.maxVisible=7]
 */
export function usePagination(options = {}) {
    const { currentPage, totalPages, maxVisible = 7 } = options

    const pages = computed(() => {
        return calculatePaginationPages(currentPage, totalPages, maxVisible)
    })

    const hasPrev = computed(() => {
        const current = unref(currentPage) || 1
        return current > 1
    })

    const hasNext = computed(() => {
        const current = unref(currentPage) || 1
        const total = unref(totalPages) || 0
        return current < total
    })

    const goToPage = (page) => {
        if (!currentPage) return
        const total = unref(totalPages) || 1
        const target = Math.max(1, Math.min(total, Number(page) || 1))
        currentPage.value = target
    }

    const prevPage = () => {
        if (hasPrev.value) {
            goToPage((unref(currentPage) || 1) - 1)
        }
    }

    const nextPage = () => {
        if (hasNext.value) {
            goToPage((unref(currentPage) || 1) + 1)
        }
    }

    return {
        pages,
        hasPrev,
        hasNext,
        goToPage,
        prevPage,
        nextPage,
        calculatePaginationPages
    }
}

/**
 * Composable for slicing datasets into pages and calculating page totals.
 *
 * @param {import('vue').Ref<Array>|Array} sourceData
 * @param {Object} [options]
 * @param {import('vue').Ref<number>} [options.currentPage]
 * @param {import('vue').Ref<number>} [options.itemsPerPage]
 */
export function usePagedData(sourceData, options = {}) {
    const currentPage = options.currentPage || ref(1)
    const itemsPerPage = options.itemsPerPage || ref(100)

    const isPaginationEnabled = computed(() => {
        const list = unref(sourceData) || []
        const perPage = unref(itemsPerPage) || 100
        return list.length > perPage
    })

    const totalPages = computed(() => {
        const list = unref(sourceData) || []
        const perPage = unref(itemsPerPage) || 100
        return Math.ceil(list.length / perPage)
    })

    watch(totalPages, count => {
        if (currentPage.value > count) currentPage.value = Math.max(1, count)
    })

    const paginatedData = computed(() => {
        const list = unref(sourceData) || []
        if (!isPaginationEnabled.value) return list
        const perPage = unref(itemsPerPage) || 100
        const page = unref(currentPage) || 1
        const start = (page - 1) * perPage
        return list.slice(start, start + perPage)
    })

    const getRowIndex = (index) => {
        const page = unref(currentPage) || 1
        const perPage = unref(itemsPerPage) || 100
        return isPaginationEnabled.value ? (page - 1) * perPage + index + 1 : index + 1
    }

    return {
        currentPage,
        itemsPerPage,
        isPaginationEnabled,
        totalPages,
        paginatedData,
        getRowIndex
    }
}
