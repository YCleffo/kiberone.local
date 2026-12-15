import { beforeEach, describe, expect, it, vi } from 'vitest'
import { setupTestPinia } from '@/tests/helpers'

vi.mock('@/shared/lib/http/axios.js', async () => {
    const { createAxiosMock } = await vi.importActual('@/tests/helpers')
    return { default: createAxiosMock() }
})

import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useTaskStore } from '@/features/staff/stores/taskStore.js'

const birthday = (overrides = {}) => ({
    direction: 'happy',
    title: 'happy',
    description: 'Ученик',
    date: '2027-01-15',
    time: '10:00',
    group_name: 'Группа',
    user_id: 1,
    age: 14,
    ...overrides
})

describe('taskStore birthdays', () => {
    beforeEach(() => {
        setupTestPinia()
        vi.clearAllMocks()
    })

    it('loads birthdays for the requested months range and caches loaded months', async () => {
        api.get.mockResolvedValueOnce({
            data: {
                success: true,
                tasks: [
                    birthday({ date: '2027-01-15', user_id: 66, description: 'Лев Юшкевич' }),
                    birthday({ date: '2027-02-02', user_id: 47, description: 'Артём Вахрушев' })
                ]
            }
        })

        const store = useTaskStore()
        await store.ensureBirthdayMonths([
            { year: 2027, month: 0 },
            { year: 2027, month: 1 }
        ])

        expect(api.get).toHaveBeenCalledWith(apiConfig.getBirthdays, {
            params: { start_date: '2027-01-01', end_date: '2027-02-28' },
            signal: expect.any(AbortSignal)
        })
        expect(store.tasks).toHaveLength(2)
        expect(store.tasks.map((task) => task.id)).toEqual([
            'birthday-66-2027-01-15',
            'birthday-47-2027-02-02'
        ])
        expect(store.tasks[0].age).toBe(14)

        await store.ensureBirthdayMonths([
            { year: 2027, month: 0 },
            { year: 2027, month: 1 }
        ])
        expect(api.get).toHaveBeenCalledTimes(1)
    })

    it('fetches only missing months when the viewed window shifts and keeps previous years', async () => {
        const store = useTaskStore()
        api.get.mockResolvedValue({
            data: {
                success: true,
                tasks: [birthday({ date: '2027-01-15', user_id: 66 })]
            }
        })

        await store.ensureBirthdayMonths([{ year: 2027, month: 0 }])
        await store.ensureBirthdayMonths([{ year: 2027, month: 1 }])

        expect(api.get).toHaveBeenCalledTimes(2)
        expect(api.get).toHaveBeenLastCalledWith(apiConfig.getBirthdays, {
            params: { start_date: '2027-02-01', end_date: '2027-02-28' },
            signal: expect.any(AbortSignal)
        })
        expect(store.tasks).toHaveLength(1)
    })

    it('merges loaded birthdays with regular tasks and refreshes requested birthday months', async () => {
        const store = useTaskStore()
        api.get.mockResolvedValueOnce({
            data: {
                success: true,
                tasks: [birthday({ date: '2027-01-15', user_id: 66 })]
            }
        })
        await store.ensureBirthdayMonths([{ year: 2027, month: 0 }])

        api.post.mockResolvedValueOnce({
            data: { data: [{ id: 10, direction: 'task', description: 'Задача' }] }
        })
        await store.loadTasks()

        expect(store.tasks.map((task) => task.id)).toEqual([10, 'birthday-66-2027-01-15'])

        api.post.mockResolvedValueOnce({
            data: { data: [{ id: 10, direction: 'task', description: 'Задача' }] }
        })
        api.get.mockResolvedValueOnce({
            data: {
                success: true,
                tasks: [birthday({ date: '2027-01-15', user_id: 66, age: 15 })]
            }
        })
        await store.loadTasks(true)

        expect(api.post).toHaveBeenCalledTimes(2)
        expect(api.get).toHaveBeenCalledTimes(2)
        expect(store.tasks).toHaveLength(2)
        expect(store.tasks[1].age).toBe(15)
    })
})
