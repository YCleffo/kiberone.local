import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import apiConfig from '@/apiConfig'
import api from '@/shared/lib/http/axios.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'

vi.mock('@/shared/lib/http/axios.js', () => ({
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() }
}))

vi.mock('@/features/staff/stores/studentDirectoryStore.js', () => ({
    useStudentDirectoryStore: () => ({ loadStudents: vi.fn().mockResolvedValue([]) })
}))

describe('group mutations', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        vi.resetAllMocks()
        api.get.mockResolvedValue({ status: 200, headers: {}, data: { success: true, data: [] } })
    })

    it('sends the schedule and roster together on create and edit', async () => {
        const groups = useGroupsStore()
        const created = { status: 200, headers: {}, data: { success: true, data: { group_id: 4 } } }
        api.post.mockResolvedValue(created)
        api.patch.mockResolvedValue(created)
        const payload = { day: 'Пн', time: '16:00', student_ids: [17] }
        expect(await groups.addGroup(payload)).toEqual({ success: true, groupId: 4 })
        expect(api.post).toHaveBeenCalledExactlyOnceWith(apiConfig.addGroup, payload)

        expect(await groups.updateGroup(4, { ...payload, student_ids: [] })).toEqual({
            success: true,
            groupId: 4
        })
        expect(api.patch).toHaveBeenCalledExactlyOnceWith(apiConfig.updateGroup(4), {
            ...payload,
            student_ids: []
        })
    })

    it('shows the reason a group cannot be deleted and keeps it selected', async () => {
        const groups = useGroupsStore()
        groups.setCurrentGroup({ id: 4 })
        const message = 'Группу с учебной историей или учениками удалить нельзя.'
        api.delete.mockRejectedValue({
            response: { status: 409, data: { success: false, error: { message } } }
        })

        expect(await groups.removeGroup(4)).toEqual({ success: false, message })
        expect(api.delete).toHaveBeenCalledExactlyOnceWith(apiConfig.delGroup(4))
        expect(groups.currentGroup.id).toBe(4)
    })
})
