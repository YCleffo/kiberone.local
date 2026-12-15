import { defineStore } from 'pinia'
import apiConfig from '@/apiConfig'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData, getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'

export const useAuditLogStore = defineStore('auditLogStore', {
    state: () => ({
        logs: [],
        total: 0,
        page: 1,
        pageSize: 20,
        sortBy: '',
        sortDirection: 'asc',
        searchQuery: '',
        selectedCategory: 'all',
        selectedResult: 'all',
        dateFrom: '',
        dateTo: '',
        isLoading: false,
        error: null,
        selectedEvent: null,
        isDetailModalOpen: false
    }),

    getters: {
        totalPages: (state) => Math.max(1, Math.ceil(state.total / state.pageSize)),
        hasActiveFilters: (state) =>
            Boolean(
                state.searchQuery ||
                state.selectedCategory !== 'all' ||
                state.selectedResult !== 'all' ||
                state.dateFrom ||
                state.dateTo
            )
    },

    actions: {
        async fetchLogs() {
            this.isLoading = true
            this.error = null

            try {
                const params = {
                    page: this.page,
                    pageSize: this.pageSize
                }

                if (this.searchQuery.trim()) {
                    params.search = this.searchQuery.trim()
                }

                if (this.selectedCategory && this.selectedCategory !== 'all') {
                    params.category = this.selectedCategory
                }

                if (this.selectedResult && this.selectedResult !== 'all') {
                    params.result = this.selectedResult
                }

                if (this.dateFrom) {
                    params.from = this.dateFrom
                }

                if (this.dateTo) {
                    params.to = this.dateTo
                }

                if (this.sortBy) {
                    params.sort_by = this.sortBy
                    params.sort_dir = this.sortDirection === 'desc' ? 'desc' : 'asc'
                }

                const response = await api.get(apiConfig.auditEvents, { params })
                const data = unwrapApiData(response)

                this.logs = Array.isArray(data.items)
                    ? data.items
                    : Array.isArray(response?.data?.items)
                      ? response.data.items
                      : []
                this.total = Number(data.total ?? response?.data?.total ?? this.logs.length)
                this.page = Number(data.page ?? response?.data?.page ?? this.page)
                this.pageSize = Number(data.pageSize ?? response?.data?.pageSize ?? this.pageSize)

                return this.logs
            } catch (err) {
                this.error = getApiErrorMessage(err, 'Не удалось загрузить журнал активности.')
                return []
            } finally {
                this.isLoading = false
            }
        },

        async setPage(newPage) {
            if (newPage < 1 || (this.total > 0 && newPage > this.totalPages)) return
            this.page = newPage
            return this.fetchLogs()
        },

        async setSort(sortBy, sortDirection = 'asc') {
            this.sortBy = sortBy || ''
            this.sortDirection = sortDirection === 'desc' ? 'desc' : 'asc'
            this.page = 1
            return this.fetchLogs()
        },

        async setSearch(query) {
            this.searchQuery = query
            this.page = 1
            return this.fetchLogs()
        },

        async setCategory(category) {
            this.selectedCategory = category
            this.page = 1
            return this.fetchLogs()
        },

        async setResult(result) {
            this.selectedResult = result
            this.page = 1
            return this.fetchLogs()
        },

        async setDateRange(from, to) {
            this.dateFrom = from || ''
            this.dateTo = to || ''
            this.page = 1
            return this.fetchLogs()
        },

        async resetFilters() {
            this.searchQuery = ''
            this.selectedCategory = 'all'
            this.selectedResult = 'all'
            this.dateFrom = ''
            this.dateTo = ''
            this.page = 1
            return this.fetchLogs()
        },

        openDetail(event) {
            this.selectedEvent = event
            this.isDetailModalOpen = true
        },

        closeDetail() {
            this.selectedEvent = null
            this.isDetailModalOpen = false
        }
    }
})
