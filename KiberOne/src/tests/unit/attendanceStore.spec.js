import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import apiConfig from '@/apiConfig'
import api from '@/shared/lib/http/axios.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'

vi.mock('@/shared/lib/http/axios.js', () => ({
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() }
}))

describe('attendanceStore deleteAttendanceRecord', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        vi.clearAllMocks()
    })

    it('deletes attendance record and removes it from local state', async () => {
        const store = useAttendanceStore()
        store.attendance = [
            { id: 11, student_id: 1 },
            { id: 12, student_id: 2 }
        ]
        store.records = {
            '1': { '5': { a: { id: 11 }, b: { id: 12 } } }
        }
        api.delete.mockResolvedValue({
            data: { success: true, message: 'Запись посещаемости удалена.' }
        })

        const result = await store.deleteAttendanceRecord(11)

        expect(api.delete).toHaveBeenCalledWith(apiConfig.deleteAttendanceRecord(11))
        expect(result).toMatchObject({ success: true })
        expect(store.attendance).toEqual([{ id: 12, student_id: 2 }])
        expect(store.records['1']['5']).toEqual({ b: { id: 12 } })
    })

    it('returns error message on failed deletion', async () => {
        const store = useAttendanceStore()
        const message = 'Запись посещаемости не найдена.'
        api.delete.mockRejectedValue({
            response: { status: 404, data: { success: false, error: { message } } }
        })

        const result = await store.deleteAttendanceRecord(999)

        expect(result).toEqual({ success: false, message })
    })
})
