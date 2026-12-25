import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import apiConfig from '@/apiConfig'
import api from '@/shared/lib/http/axios.js'
import { canSubmitHomework, hasHomeworkFeedback, isAwaitingReview } from '@/shared/lib/homeworkStatus.js'
import { useHomeworkStore } from '@/features/homework/stores/homeworkStore.js'

vi.mock('@/shared/lib/http/axios.js', () => ({
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() }
}))

vi.mock('@/shared/stores/interface/toastStore.js', () => ({
    useToastStore: () => ({ addToast: vi.fn() })
}))

vi.mock('@/shared/stores/interface/errorModalStore.js', () => ({
    useErrorModalStore: () => ({ openErrorModal: vi.fn() })
}))

vi.mock('@/features/student/stores/userStore.js', () => ({
    useUserStore: () => ({ user: { id: 1, role: 'tutor' } })
}))

vi.mock('@/features/parent/stores/parentStore.js', () => ({
    useParentStore: () => ({ isAuthenticated: false })
}))

describe('homeworkStore mutations', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        vi.clearAllMocks()
        api.get.mockResolvedValue({ status: 200, headers: {}, data: { success: true, data: [] } })
    })

    it('preserves all canonical submission statuses and their allowed actions', async () => {
        const statuses = ['not_submitted', 'submitted', 'in_review', 'accepted', 'revision_required']
        const homeworks = statuses.map((status, id) => ({ id, submission: { status } }))
        api.get.mockResolvedValueOnce({ status: 200, headers: {}, data: { success: true, data: homeworks } })
        const store = useHomeworkStore()
        await store.fetchHomeworks()
        expect(store.homeworks.map((hw) => hw.submission.status)).toEqual(statuses)
        expect(statuses.filter(canSubmitHomework)).toEqual(['not_submitted', 'revision_required'])
        expect(statuses.filter(isAwaitingReview)).toEqual(['submitted', 'in_review'])
        expect(statuses.filter(hasHomeworkFeedback)).toEqual(['accepted', 'revision_required'])
    })

    it('creates homework with FormData and progress callback', async () => {
        const store = useHomeworkStore()
        const progress = vi.fn()
        const formData = new FormData()
        api.post.mockResolvedValue({ data: { success: true, homework: { id: 9 } } })

        expect(await store.createHomework(formData, progress)).toBe(true)
        expect(api.post).toHaveBeenCalledWith(apiConfig.homeworkCreate, formData, {
            onUploadProgress: progress
        })
        expect(api.get).toHaveBeenCalledWith(apiConfig.homeworkIndex, {})
    })

    it('updates homework via POST form endpoint and refreshes list', async () => {
        const store = useHomeworkStore()
        const progress = vi.fn()
        const formData = new FormData()
        api.post.mockResolvedValue({ data: { success: true, homework: { id: 4 } } })

        expect(await store.updateHomework(4, formData, progress)).toBe(true)
        expect(api.post).toHaveBeenCalledWith(apiConfig.homeworkUpdate(4), formData, {
            onUploadProgress: progress
        })
        expect(api.get).toHaveBeenCalledWith(apiConfig.homeworkIndex, {})
    })

    it('deletes homework and returns false on API error', async () => {
        const store = useHomeworkStore()
        api.delete.mockResolvedValueOnce({ data: { success: true } })
        expect(await store.deleteHomework(7)).toBe(true)
        expect(api.delete).toHaveBeenCalledWith(apiConfig.homeworkDelete(7))

        api.delete.mockRejectedValueOnce({
            response: { status: 409, data: { success: false, error: { message: 'Ошибка' } } }
        })
        expect(await store.deleteHomework(7)).toBe(false)
    })

    it('deletes a submission and refreshes homework state', async () => {
        const store = useHomeworkStore()
        api.delete.mockResolvedValue({ data: { success: true, message: 'Ответ удалён.' } })

        expect(await store.deleteSubmission(12)).toBe(true)
        expect(api.delete).toHaveBeenCalledWith(apiConfig.deleteHomeworkSubmission(12))
        expect(api.get).toHaveBeenCalledWith(apiConfig.homeworkIndex, {})
    })
})
