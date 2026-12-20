import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import apiConfig from '@/apiConfig'
import api from '@/shared/lib/http/axios.js'
import { useTypingSession } from '@/features/typing/useTypingSession.js'
import { createStorageMock } from '@/tests/helpers'

vi.mock('@/shared/lib/http/axios.js', () => ({
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() }
}))

let mockUser = { id: 1, role: 'student' }
vi.mock('@/features/student/stores/userStore.js', () => ({
    useUserStore: () => ({
        get user() {
            return mockUser
        }
    })
}))

const HISTORY_KEY = 'kiberone.typing.history.v1'

const createSession = () => {
    let session = null
    const wrapper = mount(
        defineComponent({
            setup() {
                session = useTypingSession()
                return () => h('div')
            }
        })
    )
    return { session, wrapper }
}

describe('useTypingSession removeHistoryItem', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        vi.clearAllMocks()
        mockUser = { id: 1, role: 'student' }
        Object.defineProperty(globalThis, 'localStorage', {
            value: createStorageMock(),
            configurable: true
        })
    })

    it('deletes a remote server result and updates local history and storage', async () => {
        localStorage.setItem(
            HISTORY_KEY,
            JSON.stringify([
                { id: 'server-15', serverId: 15, wpm: 60 },
                { id: 'local-1', wpm: 40 }
            ])
        )
        api.delete.mockResolvedValue({ data: { success: true, data: { id: 15, deleted: 1 } } })

        const { session, wrapper } = createSession()
        const result = await session.removeHistoryItem(session.history.value[0])

        expect(api.delete).toHaveBeenCalledWith(apiConfig.deleteTypingResult(15))
        expect(result).toEqual({ success: true })
        expect(session.history.value.map((item) => item.id)).toEqual(['local-1'])
        expect(JSON.parse(localStorage.getItem(HISTORY_KEY))).toEqual([
            { id: 'local-1', wpm: 40 }
        ])
        wrapper.unmount()
    })

    it('removes local-only results without calling the API', async () => {
        localStorage.setItem(
            HISTORY_KEY,
            JSON.stringify([{ id: 'local-1', wpm: 40 }])
        )

        const { session, wrapper } = createSession()
        const result = await session.removeHistoryItem(session.history.value[0])

        expect(api.delete).not.toHaveBeenCalled()
        expect(result.success).toBe(true)
        expect(session.history.value).toEqual([])
        wrapper.unmount()
    })

    it('clears remote and local history only after a successful response', async () => {
        localStorage.setItem(HISTORY_KEY, JSON.stringify([{ id: 'server-15', serverId: 15, wpm: 60 }]))
        const { session, wrapper } = createSession()
        api.delete.mockResolvedValueOnce({ data: { success: false } })
        expect(await session.clearHistory()).toBe(false)
        expect(session.history.value).toHaveLength(1)
        expect(localStorage.getItem(HISTORY_KEY)).not.toBeNull()
        api.delete.mockResolvedValueOnce({ data: { success: true, data: { deleted: 1 } } })
        expect(await session.clearHistory()).toBe(true)
        expect(api.delete).toHaveBeenLastCalledWith(apiConfig.studentTypingResults)
        expect(session.history.value).toEqual([])
        expect(localStorage.getItem(HISTORY_KEY)).toBeNull()
        wrapper.unmount()
    })

    it('does not restore cleared history from a late history response', async () => {
        localStorage.setItem(HISTORY_KEY, JSON.stringify([{ id: 'server-15', serverId: 15, wpm: 60 }]))
        let finishHistory
        api.get.mockImplementationOnce(() => new Promise((resolve) => { finishHistory = resolve }))
        api.delete.mockResolvedValueOnce({ data: { success: true, data: { deleted: 1 } } })
        const { session, wrapper } = createSession()
        const loading = session.loadRemoteHistory()
        expect(await session.clearHistory()).toBe(true)
        finishHistory({ data: { success: true, data: { records: [{ id: 15, wpm: 60 }] } } })
        await loading
        expect(session.history.value).toEqual([])
        expect(localStorage.getItem(HISTORY_KEY)).toBeNull()
        wrapper.unmount()
    })

    it('keeps history when server deletion fails', async () => {
        localStorage.setItem(
            HISTORY_KEY,
            JSON.stringify([{ id: 'server-15', serverId: 15, wpm: 60 }])
        )
        const message = 'Результат не найден.'
        api.delete.mockRejectedValue({
            response: { status: 404, data: { success: false, error: { message } } }
        })

        const { session, wrapper } = createSession()
        const result = await session.removeHistoryItem(session.history.value[0])

        expect(result).toEqual({ success: false, message })
        expect(session.history.value).toHaveLength(1)
        wrapper.unmount()
    })
})
