import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import apiConfig from '@/apiConfig'
import api from '@/shared/lib/http/axios.js'
import { useGroupModulesStore } from '@/features/staff/stores/groupModulesStore.js'

vi.mock('@/shared/lib/http/axios.js', () => ({
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() }
}))

describe('groupModulesStore deleteGroupModule', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        vi.clearAllMocks()
        api.get.mockResolvedValue({ data: { success: true, data: [] } })
    })

    it('deletes group module and reloads modules list', async () => {
        const store = useGroupModulesStore()
        store.currentGroupModule = { id: 5, group_id: 2 }
        api.delete.mockResolvedValue({ data: { success: true, message: 'Удалён' } })

        const result = await store.deleteGroupModule(5, 2)

        expect(api.delete).toHaveBeenCalledWith(apiConfig.deleteGroupModule(5))
        expect(api.get).toHaveBeenCalledWith(apiConfig.groupModules(2), { suppressErrorModal: true })
        expect(result).toMatchObject({ success: true, message: 'Удалён' })
        expect(store.currentGroupModule).toBeNull()
    })

    it('returns backend error data when module has lessons', async () => {
        const store = useGroupModulesStore()
        const message = 'Нельзя удалить модуль группы, пока в нём есть занятия.'
        api.delete.mockRejectedValue({
            response: { status: 409, data: { success: false, error: { message } } }
        })

        const result = await store.deleteGroupModule(5, 2)

        expect(result).toEqual({ success: false, error: { message } })
        expect(api.get).not.toHaveBeenCalled()
    })
})
