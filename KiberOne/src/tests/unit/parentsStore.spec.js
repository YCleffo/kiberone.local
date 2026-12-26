import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import apiConfig from '@/apiConfig'
import api from '@/shared/lib/http/axios.js'
import { useParentsStore } from '@/features/staff/stores/parentsStore.js'

vi.mock('@/shared/lib/http/axios.js', () => ({
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() }
}))

describe('parentsStore', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        vi.clearAllMocks()
    })

    it('loads parents and invites with query params', async () => {
        const store = useParentsStore()
        api.get
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    parents: [{ id: 1, first_name: 'Иван', status: 'active' }],
                    data: [{ id: 1, first_name: 'Иван', status: 'active' }]
                }
            })
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    invites: [{ id: 3, status: 'active' }],
                    data: [{ id: 3, status: 'active' }]
                }
            })

        const parentsResult = await store.loadParents({ status: 'active', limit: 200 })
        const invitesResult = await store.loadParentInvites({ limit: 200 })

        expect(parentsResult.success).toBe(true)
        expect(store.parents).toHaveLength(1)
        expect(invitesResult.success).toBe(true)
        expect(store.parentInvites).toHaveLength(1)
        expect(api.get).toHaveBeenNthCalledWith(1, apiConfig.parents, {
            params: { status: 'active', limit: 200 },
            suppressErrorModal: true
        })
        expect(api.get).toHaveBeenNthCalledWith(2, apiConfig.parentInvites, {
            params: { limit: 200 },
            suppressErrorModal: true
        })
    })

    it('creates, updates and deletes parent with local state sync', async () => {
        const store = useParentsStore()
        api.post.mockResolvedValueOnce({
            data: {
                success: true,
                parent: { id: 10, first_name: 'Пётр', email: 'p@example.com', status: 'pending' },
                tempPassword: 'Tmp12345'
            }
        })

        const created = await store.createParent({
            first_name: 'Пётр',
            last_name: 'Иванов',
            email: 'p@example.com',
            status: 'pending'
        })
        expect(api.post).toHaveBeenCalledWith(apiConfig.parents, expect.any(Object))
        expect(created.success).toBe(true)
        expect(created.tempPassword).toBe('Tmp12345')
        expect(store.parents[0].id).toBe(10)

        api.patch.mockResolvedValueOnce({
            data: {
                success: true,
                parent: { id: 10, first_name: 'Пётр', phone: '+7999', status: 'active' }
            }
        })
        const updated = await store.updateParent(10, { phone: '+7999', status: 'active' })
        expect(api.patch).toHaveBeenCalledWith(apiConfig.parent(10), {
            phone: '+7999',
            status: 'active'
        })
        expect(updated.success).toBe(true)
        expect(store.parents[0].phone).toBe('+7999')

        api.delete.mockResolvedValueOnce({
            data: { success: true, message: 'Родитель удалён.' }
        })
        const deleted = await store.deleteParent(10)
        expect(api.delete).toHaveBeenCalledWith(apiConfig.parent(10))
        expect(deleted.success).toBe(true)
        expect(store.parents).toHaveLength(0)
    })

    it('updates status and links/unlinks students', async () => {
        const store = useParentsStore()
        store.parents = [{ id: 10, children: [] }]

        api.post.mockResolvedValueOnce({
            data: {
                success: true,
                parent: { id: 10, status: 'blocked' }
            }
        })
        const statusResult = await store.updateParentStatus(10, 'blocked')
        expect(api.post).toHaveBeenCalledWith(apiConfig.parentStatus(10), {
            status: 'blocked'
        })
        expect(statusResult.success).toBe(true)
        expect(store.parents[0].status).toBe('blocked')

        api.post.mockResolvedValueOnce({
            data: {
                success: true,
                link: { id: 1, parent_id: 10, student_id: 7, relation: 'мама' },
                children: [{ student_id: 7, full_name: 'Ученик Семь' }]
            }
        })
        const linkResult = await store.linkParentStudent(10, 7, 'мама')
        expect(api.post).toHaveBeenCalledWith(apiConfig.parentStudents(10), {
            student_id: 7,
            relation: 'мама'
        })
        expect(linkResult.success).toBe(true)
        expect(store.parents[0].children).toHaveLength(1)

        api.delete.mockResolvedValueOnce({
            data: { success: true, message: 'Связь удалена.' }
        })
        const unlinkResult = await store.unlinkParentStudent(10, 7)
        expect(api.delete).toHaveBeenCalledWith(apiConfig.parentStudent(10, 7))
        expect(unlinkResult.success).toBe(true)
        expect(store.parents[0].children).toHaveLength(0)
    })

    it('revokes and deletes parent invites', async () => {
        const store = useParentsStore()
        store.parentInvites = [
            { id: 3, status: 'active' },
            { id: 4, status: 'active' }
        ]

        api.post.mockResolvedValueOnce({
            data: { success: true, invite: { id: 3, status: 'revoked' } }
        })
        const revokeResult = await store.revokeParentInvite(3)
        expect(api.post).toHaveBeenCalledWith(apiConfig.revokeParentInvite(3), {})
        expect(revokeResult.success).toBe(true)
        expect(store.parentInvites[0].status).toBe('revoked')

        api.delete.mockResolvedValueOnce({
            data: { success: true, message: 'Приглашение удалено.' }
        })
        const deleteResult = await store.deleteParentInvite(4)
        expect(api.delete).toHaveBeenCalledWith(apiConfig.parentInvite(4))
        expect(deleteResult.success).toBe(true)
        expect(store.parentInvites.map((invite) => invite.id)).toEqual([3])
    })

    it('normalizes validation errors', async () => {
        const store = useParentsStore()
        const message = 'Email уже используется другим аккаунтом.'
        api.post.mockRejectedValue({
            response: { status: 422, data: { success: false, error: { message } } }
        })

        const result = await store.createParent({ email: 'dup@example.com' })

        expect(result).toMatchObject({ success: false, message })
    })
})
