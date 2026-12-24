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
const PENDING_KEY = 'kiberone.typing.pending.v1'

const successResponse = (data) => ({
    status: 200,
    headers: {},
    data: { success: true, data }
})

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

    it('starts on input, pauses the clock and resumes only when typing changes', () => {
        vi.useFakeTimers()
        const { session, wrapper } = createSession()
        try {
            session.updateConfig({ submode: 'time', timeLimitSeconds: 15 })
            vi.advanceTimersByTime(2000)
            expect(session.elapsedMs.value).toBe(0)
            expect(session.isRunning.value).toBe(false)

            session.onInput({ target: { value: 'a' } })
            expect(session.isRunning.value).toBe(true)
            vi.advanceTimersByTime(1200)
            session.pauseTyping()
            expect(session.isRunning.value).toBe(false)
            expect(session.typedText.value).toBe('a')
            expect(session.elapsedMs.value).toBe(1200)
            vi.advanceTimersByTime(20000)
            expect(session.elapsedMs.value).toBe(1200)
            expect(session.result.value).toBeNull()

            session.onInput({ target: { value: 'a' } })
            expect(session.isRunning.value).toBe(false)
            session.onInput({ target: { value: 'ab' } })
            expect(session.isRunning.value).toBe(true)
            vi.advanceTimersByTime(800)
            session.pauseTyping()
            expect(session.elapsedMs.value).toBe(2000)
            session.repeatPrompt()
            expect(session.hasStartedTyping.value).toBe(false)
            expect(session.elapsedMs.value).toBe(0)
        } finally {
            wrapper.unmount()
            vi.useRealTimers()
        }
    })

    it('counts mistyped characters for the live error counter', () => {
        vi.useFakeTimers()
        const { session, wrapper } = createSession()
        try {
            const target = session.promptText.value
            session.onInput({ target: { value: 'zz' } })
            expect(session.inputErrors.value).toBe(2)
            session.onInput({ target: { value: target.slice(0, 2) } })
            expect(session.inputErrors.value).toBe(2)
            session.onInput({ target: { value: target.slice(0, 3) } })
            expect(session.inputErrors.value).toBe(2)
        } finally {
            wrapper.unmount()
            vi.useRealTimers()
        }
    })
})

describe('useTypingSession result persistence', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        vi.clearAllMocks()
        mockUser = { id: 1, role: 'student' }
        Object.defineProperty(globalThis, 'localStorage', {
            value: createStorageMock(),
            configurable: true
        })
    })

    it('sends a generated attempt_id and counts words from the typed text', async () => {
        api.post.mockResolvedValue(successResponse({ record: null, monthly_record: null }))
        const { session, wrapper } = createSession()
        const typed = session.promptText.value.split(' ').slice(0, 2).join(' ')
        session.onInput({ target: { value: typed } })
        session.finishTyping()

        await vi.waitFor(() => expect(api.post).toHaveBeenCalledTimes(1))
        expect(api.post.mock.calls[0][0]).toBe(apiConfig.studentTypingResults)
        const payload = api.post.mock.calls[0][1]
        expect(payload.attempt_id).toMatch(/^[a-f0-9]{32}$/)
        expect(payload.words).toBe(2)
        expect(payload.chars).toBe(typed.length)
        expect(session.history.value[0].attemptId).toBe(payload.attempt_id)
        wrapper.unmount()
    })

    it('queues a failed save, reports the error and retries it', async () => {
        api.post.mockRejectedValueOnce({
            response: { status: 500, data: { message: 'Внутренняя ошибка сервера' } }
        })
        const { session, wrapper } = createSession()
        session.onInput({ target: { value: 'cat' } })
        session.finishTyping()

        await vi.waitFor(() =>
            expect(session.saveError.value).toBe('Внутренняя ошибка сервера')
        )
        const stored = JSON.parse(localStorage.getItem(PENDING_KEY))
        expect(stored).toHaveLength(1)
        expect(stored[0].payload.attempt_id).toMatch(/^[a-f0-9]{32}$/)
        expect(session.history.value[0].attemptId).toBe(stored[0].attemptId)

        api.post.mockResolvedValueOnce(
            successResponse({
                record: {
                    id: 77,
                    attempt_id: stored[0].attemptId,
                    wpm: 12,
                    created_at: '2026-12-22 12:00:00'
                },
                monthly_record: null
            })
        )
        await session.retrySave()

        expect(api.post).toHaveBeenCalledTimes(2)
        expect(api.post.mock.calls[1][1]).toEqual(stored[0].payload)
        expect(session.saveError.value).toBe('')
        expect(JSON.parse(localStorage.getItem(PENDING_KEY))).toEqual([])
        expect(session.history.value[0].serverId).toBe(77)
        expect(session.history.value[0].id).toBe(stored[0].localId)
        wrapper.unmount()
    })

    it('retries queued results restored from localStorage on the next visit', async () => {
        localStorage.setItem(
            PENDING_KEY,
            JSON.stringify([
                {
                    attemptId: 'abc123',
                    localId: 'local-9',
                    payload: {
                        attempt_id: 'abc123',
                        wpm: 30,
                        words: 3,
                        mode: 'time',
                        language: 'en',
                        elapsed_ms: 10000
                    }
                }
            ])
        )
        localStorage.setItem(
            HISTORY_KEY,
            JSON.stringify([
                { id: 'local-9', attemptId: 'abc123', wpm: 30, completedAt: '2026-12-22T10:00:00' }
            ])
        )
        api.get.mockResolvedValue(successResponse({ records: [] }))
        api.post.mockResolvedValue(
            successResponse({
                record: {
                    id: 90,
                    attempt_id: 'abc123',
                    wpm: 30,
                    created_at: '2026-12-22 10:00:00'
                },
                monthly_record: null
            })
        )

        const { session, wrapper } = createSession()
        await session.loadRemoteHistory()

        expect(api.post).toHaveBeenCalledTimes(1)
        expect(api.post.mock.calls[0][1]).toMatchObject({ attempt_id: 'abc123' })
        expect(localStorage.getItem(PENDING_KEY)).toBe('[]')
        expect(session.history.value[0].serverId).toBe(90)
        wrapper.unmount()
    })

    it('merges remote history by attempt_id and keeps unsaved local results', async () => {
        localStorage.setItem(
            HISTORY_KEY,
            JSON.stringify([
                { id: 'local-1', attemptId: 'a1', wpm: 40, completedAt: '2026-12-22T10:00:00' },
                { id: 'local-2', attemptId: 'a2', wpm: 42, completedAt: '2026-12-22T09:00:00' }
            ])
        )
        api.get.mockResolvedValue(
            successResponse({
                records: [
                    { id: 7, attempt_id: 'a1', wpm: 40, created_at: '2026-12-22 10:00:00' },
                    { id: 8, attempt_id: 'a3', wpm: 55, created_at: '2026-12-22 08:00:00' }
                ]
            })
        )

        const { session, wrapper } = createSession()
        await session.loadRemoteHistory()

        expect(session.history.value.map((item) => item.id)).toEqual([
            'server-7',
            'local-2',
            'server-8'
        ])
        expect(api.post).not.toHaveBeenCalled()
        wrapper.unmount()
    })

    it('drops a pending result deleted on the server instead of retrying forever', async () => {
        localStorage.setItem(
            PENDING_KEY,
            JSON.stringify([
                { attemptId: 'gone-1', localId: 'local-1', payload: { attempt_id: 'gone-1' } }
            ])
        )
        api.get.mockResolvedValue(successResponse({ records: [] }))
        api.post.mockRejectedValue({
            response: { status: 409, data: { message: 'Результат этой попытки удалён.' } }
        })

        const { session, wrapper } = createSession()
        await session.loadRemoteHistory()

        expect(api.post).toHaveBeenCalledTimes(1)
        expect(JSON.parse(localStorage.getItem(PENDING_KEY))).toEqual([])
        expect(session.saveError.value).toBe('')
        wrapper.unmount()
    })

    it('clears the offline queue together with history', async () => {
        localStorage.setItem(
            PENDING_KEY,
            JSON.stringify([{ attemptId: 'a9', localId: 'l9', payload: { attempt_id: 'a9' } }])
        )
        localStorage.setItem(HISTORY_KEY, JSON.stringify([{ id: 'l9', attemptId: 'a9' }]))
        api.delete.mockResolvedValue({ data: { success: true, data: { deleted: 1 } } })

        const { session, wrapper } = createSession()
        expect(await session.clearHistory()).toBe(true)
        expect(session.history.value).toEqual([])
        expect(localStorage.getItem(PENDING_KEY)).toBeNull()
        wrapper.unmount()
    })
})
