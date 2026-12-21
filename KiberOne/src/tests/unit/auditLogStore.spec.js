import { beforeEach, describe, expect, it, vi } from 'vitest'
import { setupTestPinia } from '@/tests/helpers'

vi.mock('@/shared/lib/http/axios.js', async () => {
    const { createAxiosMock } = await vi.importActual('@/tests/helpers')
    return { default: createAxiosMock() }
})

import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useAuditLogStore } from '../../features/staff/stores/auditLogStore.js'

describe('auditLogStore', () => {
    beforeEach(() => {
        setupTestPinia()
        vi.clearAllMocks()
    })

    it('loads activity logs with default pagination and params', async () => {
        const mockItems = [
            {
                id: 1,
                action: 'attendance.save',
                summary: 'Посещаемость: «Группа 1» на 2026-09-12 (5 присут., 0 отсут.)',
                result: 'success'
            }
        ]

        api.get.mockResolvedValueOnce({
            status: 200,
            headers: {},
            data: {
                data: {
                    items: mockItems,
                    total: 1,
                    page: 1,
                    pageSize: 20
                }
            }
        })

        const store = useAuditLogStore()
        await store.fetchLogs()

        expect(api.get).toHaveBeenCalledWith(apiConfig.auditEvents, {
            params: { page: 1, pageSize: 20 }
        })
        expect(store.logs).toEqual(mockItems)
        expect(store.total).toBe(1)
        expect(store.totalPages).toBe(1)
        expect(store.hasActiveFilters).toBe(false)
    })

    it('filters by category, result, and search query', async () => {
        api.get.mockResolvedValueOnce({
            status: 200,
            headers: {},
            data: {
                data: {
                    items: [],
                    total: 0,
                    page: 1,
                    pageSize: 20
                }
            }
        })

        const store = useAuditLogStore()
        store.selectedCategory = 'attendance'
        store.selectedResult = 'success'
        store.searchQuery = 'Иванов'

        expect(store.hasActiveFilters).toBe(true)

        await store.fetchLogs()

        expect(api.get).toHaveBeenCalledWith(apiConfig.auditEvents, {
            params: {
                page: 1,
                pageSize: 20,
                search: 'Иванов',
                category: 'attendance',
                result: 'success'
            }
        })
    })

    it('resets filters and restores page 1', async () => {
        api.get.mockResolvedValue({
            status: 200,
            headers: {},
            data: {
                data: { items: [], total: 0, page: 1, pageSize: 20 }
            }
        })

        const store = useAuditLogStore()
        store.page = 3
        store.searchQuery = 'поиск'
        store.selectedCategory = 'task'
        store.dateFrom = '2026-09-01'

        await store.resetFilters()

        expect(store.searchQuery).toBe('')
        expect(store.selectedCategory).toBe('all')
        expect(store.dateFrom).toBe('')
        expect(store.page).toBe(1)
    })

    it('requests global sorting from the server and resets to page 1', async () => {
        api.get.mockResolvedValueOnce({
            data: {
                data: { items: [], total: 45, page: 1, pageSize: 20 }
            }
        })

        const store = useAuditLogStore()
        store.page = 2

        await store.setSort('actor', 'desc')

        expect(api.get).toHaveBeenCalledWith(apiConfig.auditEvents, {
            params: {
                page: 1,
                pageSize: 20,
                sort_by: 'actor',
                sort_dir: 'desc'
            }
        })
        expect(store.sortBy).toBe('actor')
        expect(store.sortDirection).toBe('desc')
        expect(store.page).toBe(1)
    })

    it('toggles detail modal with selected event', () => {
        const store = useAuditLogStore()
        const mockEvent = { id: 42, action: 'note.create' }

        store.openDetail(mockEvent)
        expect(store.selectedEvent).toEqual(mockEvent)
        expect(store.isDetailModalOpen).toBe(true)

        store.closeDetail()
        expect(store.selectedEvent).toBeNull()
        expect(store.isDetailModalOpen).toBe(false)
    })
})
